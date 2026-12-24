<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Scheduling\Day;
use App\Workshop\Workshop;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class StageController
{
    public function __construct(private readonly StageWork $work, private readonly OrderView $view, private readonly Workshop $workshop) {}

    public function start(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('work', $stage);

        return $this->answer($this->work->start($stage, $person, $this->version($request)), $person);
    }

    public function finish(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('work', $stage);

        return $this->answer($this->work->finish($stage, $person, $this->version($request)), $person);
    }

    public function stepBack(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('stepBack', $stage);
        $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->answer(
            $this->work->stepBack($stage, $person, $this->version($request), $request->string('reason')->toString()),
            $person,
        );
    }

    public function delay(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('work', $stage);
        $request->validate([
            'days' => ['required', 'integer', 'between:0,60'],
            'reason' => ['exclude_if:days,0', 'required', 'string', 'max:500'],
        ]);

        return $this->answer($this->work->delay(
            $stage,
            $person,
            $this->version($request),
            $request->integer('days'),
            $request->string('reason')->toString(),
        ), $person);
    }

    public function hold(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('work', $stage);
        $request->validate([
            'until' => ['present', 'nullable', ...$this->workshop->dayRules()],
            'reason' => ['exclude_if:until,null', 'required', 'string', 'max:500'],
        ]);

        return $this->answer($this->work->hold(
            $stage,
            $person,
            $this->version($request),
            $request->filled('until') ? Day::of($request->string('until')->toString()) : null,
            $request->string('reason')->toString(),
        ), $person);
    }

    public function correctDates(Request $request, Stage $stage, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('correctDates', $stage);
        $rules = $this->workshop->dayRules(array_values(array_filter([
            $stage->started_on?->toString(),
            $stage->finished_on?->toString(),
        ])));
        $request->validate([
            'startedOn' => ['required', ...$rules],
            'finishedOn' => ['present', 'nullable', ...$rules],
            'reason' => ['required', 'string', 'max:500'],
        ], attributes: ['startedOn' => 'start', 'finishedOn' => 'finish']);

        return $this->answer($this->work->correctDates(
            $stage,
            $person,
            $this->version($request),
            Day::of($request->string('startedOn')->toString()),
            $request->filled('finishedOn') ? Day::of($request->string('finishedOn')->toString()) : null,
            $request->string('reason')->toString(),
        ), $person);
    }

    private function version(Request $request): int
    {
        $request->validate(['version' => ['required', 'integer', 'between:1,2147483647']]);

        return $request->integer('version');
    }

    private function answer(Order $order, Person $person): JsonResponse
    {
        return new JsonResponse(['data' => $this->view->for($person, $order)]);
    }
}
