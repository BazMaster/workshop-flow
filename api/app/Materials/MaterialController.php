<?php

declare(strict_types=1);

namespace App\Materials;

use App\Access\Person;
use App\Orders\Order;
use App\Orders\OrderView;
use App\Orders\Stage;
use App\Scheduling\Day;
use App\Workshop\Workshop;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class MaterialController
{
    /** One pasted list. */
    private const int MAX_ITEMS = 50;

    /** One delivery for several orders. */
    private const int MAX_SELECTED = 200;

    private const int MAX_NAMES = 200;

    public function __construct(
        private readonly MaterialWork $work,
        private readonly OrderView $view,
        private readonly Workshop $workshop,
    ) {}

    /** Names that were used before, the newest first, to suggest them while typing. */
    public function names(): JsonResponse
    {
        Gate::authorize('change', StageMaterial::class);

        return new JsonResponse(['data' => StageMaterial::query()
            ->groupBy('name')->orderByRaw('max(id) DESC')->limit(self::MAX_NAMES)->pluck('name')]);
    }

    public function store(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('change', StageMaterial::class);
        $this->checkCount($request->input('items'), self::MAX_ITEMS, 'items', 'Add at most '.self::MAX_ITEMS.' materials at once.');

        /** @var array{items: list<array{name: string, quantity?: string|null, unit?: string|null}>} $input */
        $input = $request->validate(
            ['items' => ['required', 'list'], 'items.*' => ['array'], ...$this->fieldRules('items.*.')],
            $this->messages('items.*.'),
            $this->fieldNames('items.*.'),
        );

        return $this->answer($this->work->add($stage, $person, $this->version($request), array_map($this->fields(...), $input['items'])), $person, 201);
    }

    public function update(Request $request, StageMaterial $material, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('change', StageMaterial::class);
        /** @var array{name: string, quantity?: string|null, unit?: string|null} $input */
        $input = $request->validate($this->fieldRules(), $this->messages(), $this->fieldNames());

        return $this->answer($this->work->change($material, $person, $this->version($request), $this->fields($input)), $person);
    }

    public function destroy(Request $request, StageMaterial $material, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('change', StageMaterial::class);

        return $this->answer($this->work->remove($material, $person, $this->version($request)), $person);
    }

    public function arrived(Request $request, #[CurrentUser] Person $person): JsonResponse
    {
        $groups = $this->groups($request, $person, 'arrive');
        $request->validate(['arrived' => ['required', 'boolean:strict']]);

        return $this->answerMany($this->work->arrive($groups, $person, $request->boolean('arrived')), $person);
    }

    public function expected(Request $request, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('setDate', StageMaterial::class);
        $groups = $this->groups($request, $person, 'setDate');

        return $this->answerMany($this->work->expect($groups, $person, $this->expectedOn($request)), $person);
    }

    public function preview(Request $request, DatePreview $preview): JsonResponse
    {
        Gate::authorize('setDate', StageMaterial::class);
        $this->checkCount($request->input('materials'), self::MAX_SELECTED, 'materials', $this->tooManySelected());
        /** @var array{materials: list<int>} $input */
        $input = $request->validate(['materials' => ['required', 'list'], 'materials.*' => ['required', 'integer:strict', 'min:1']]);

        return new JsonResponse(['data' => $preview->of($input['materials'], $this->expectedOn($request))]);
    }

    /**
     * Checks the role for every stage in the request before anything is locked or changed.
     *
     * @param  'arrive'|'setDate'  $ability
     * @return list<MaterialsOfOrder>
     */
    private function groups(Request $request, Person $person, string $ability): array
    {
        $orders = $request->input('orders');
        $selected = [];

        foreach (is_array($orders) ? $orders : [] as $order) {
            $materials = is_array($order) ? $order['materials'] ?? null : null;
            array_push($selected, ...(is_array($materials) ? array_values($materials) : []));
        }

        $this->checkCount($orders, self::MAX_SELECTED, 'orders', $this->tooManySelected());
        $this->checkCount($selected, self::MAX_SELECTED, 'orders', $this->tooManySelected());

        $ids = array_values(array_filter($selected, is_int(...)));
        $stages = Stage::query()->whereIn('id', StageMaterial::query()->whereKey($ids)->select('stage_id'))->get();

        foreach ($stages as $stage) {
            Gate::forUser($person)->authorize($ability, [StageMaterial::class, $stage]);
        }

        /** @var array{orders: list<array{id: int, version: int, materials: list<int>}>} $input */
        $input = $request->validate([
            'orders' => ['required', 'list'],
            'orders.*' => ['array'],
            'orders.*.id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'orders.*.version' => ['required', 'integer:strict', 'between:1,2147483647'],
            'orders.*.materials' => ['required', 'list'],
            'orders.*.materials.*' => ['required', 'integer:strict', 'min:1'],
        ]);

        return array_map(
            fn (array $order) => new MaterialsOfOrder($order['id'], $order['version'], array_values(array_unique($order['materials']))),
            $input['orders'],
        );
    }

    private function expectedOn(Request $request): ?Day
    {
        $request->validate(['expectedOn' => ['present', 'nullable', ...$this->workshop->dayRules()]], attributes: ['expectedOn' => 'date']);

        return $request->filled('expectedOn') ? Day::of($request->string('expectedOn')->toString()) : null;
    }

    /** @return array<string, list<string>> */
    private function fieldRules(string $prefix = ''): array
    {
        return [
            $prefix.'name' => ['required', 'string', 'max:120'],
            $prefix.'quantity' => ['bail', 'nullable', 'string', 'regex:/\A(0|[1-9][0-9]{0,6})(\.[0-9]{1,3})?\z/', 'not_regex:/\A[0.]+\z/'],
            $prefix.'unit' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    private function messages(string $prefix = ''): array
    {
        $message = 'The quantity is a number above zero, for example 24 or 2.5.';

        return [$prefix.'quantity.regex' => $message, $prefix.'quantity.not_regex' => $message];
    }

    /** @return array<string, string> */
    private function fieldNames(string $prefix = ''): array
    {
        return [$prefix.'name' => 'name', $prefix.'quantity' => 'quantity', $prefix.'unit' => 'unit'];
    }

    /**
     * @param  array{name: string, quantity?: string|null, unit?: string|null}  $input
     * @return array{name: string, quantity: string|null, unit: string|null}
     */
    private function fields(array $input): array
    {
        return ['name' => $input['name'], 'quantity' => $input['quantity'] ?? null, 'unit' => $input['unit'] ?? null];
    }

    /** The validator checks every item before it counts them, which takes many seconds for a huge list. */
    private function checkCount(mixed $list, int $limit, string $field, string $message): void
    {
        if (is_array($list) && count($list) > $limit) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function tooManySelected(): string
    {
        return 'Choose at most '.self::MAX_SELECTED.' materials at once.';
    }

    private function version(Request $request): int
    {
        $request->validate(['version' => ['required', 'integer', 'between:1,2147483647']]);

        return $request->integer('version');
    }

    private function answer(Order $order, Person $person, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $this->view->for($person, $order)], $status);
    }

    /** @param  list<Order>  $orders */
    private function answerMany(array $orders, Person $person): JsonResponse
    {
        return new JsonResponse(['data' => array_map(fn (Order $order) => $this->view->for($person, $order), $orders)]);
    }
}
