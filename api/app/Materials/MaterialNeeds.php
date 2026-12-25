<?php

declare(strict_types=1);

namespace App\Materials;

use App\Access\Person;
use App\Orders\Order;
use App\Orders\OrderState;
use App\Orders\Stage;
use App\Orders\StageNeeds;
use App\Orders\StageStatus;
use App\Orders\Wait;
use App\Scheduling\Day;
use App\Workshop\Workshop;
use Illuminate\Support\Collection;

/**
 * Tells the orders what their stages wait for. The rules are in docs/domain.md, "Materials".
 */
final readonly class MaterialNeeds implements StageNeeds
{
    /** Where a stage keeps its materials in memory. Stage does not know this module, so there is no such method in it. */
    private const string KEY = 'materials';

    public function __construct(private Workshop $workshop) {}

    public function load(Collection $stages): void
    {
        // A stage that was read again from the database has no materials yet, so old ones are never used.
        $unread = $stages->reject(fn (Stage $stage) => $stage->relationLoaded(self::KEY));

        if ($unread->isEmpty()) {
            return;
        }

        $materials = StageMaterial::query()->with('receiver')
            ->whereIn('stage_id', $unread->map(fn (Stage $stage) => $stage->id))
            ->orderBy('id')->get()->groupBy('stage_id');

        foreach ($unread as $stage) {
            $stage->setRelation(self::KEY, $materials->get($stage->id, new Collection));
        }
    }

    public function waitOf(Stage $stage): Wait
    {
        $missing = $this->of($stage)->whereNull('arrived_on');
        $dates = $missing->map(fn (StageMaterial $material) => $material->expected_on)->filter()->values()->all();

        return new Wait(
            until: $dates === [] ? null : Day::latest(...$dates),
            dateUnknown: $missing->contains(fn (StageMaterial $material) => $material->expected_on === null),
            missing: array_values($missing->map(fn (StageMaterial $material) => $material->name)->all()),
        );
    }

    public function describe(Person $person, Order $order, Stage $stage): array
    {
        $today = $this->workshop->today();
        // A cancelled order is read-only.
        $isOpen = $order->state() !== OrderState::Cancelled;
        $isDone = $stage->status() === StageStatus::Done;

        return ['materials' => [
            'items' => array_values($this->of($stage)->map(fn (StageMaterial $material) => [
                'id' => $material->id,
                'name' => $material->name,
                'quantity' => $material->shortQuantity(),
                'unit' => $material->unit,
                'expectedOn' => $material->expected_on?->toString(),
                'arrivedOn' => $material->arrived_on?->toString(),
                'arrivedBy' => $material->receiver?->name,
                'state' => $material->state($today)->value,
            ])->all()),
            'can' => [
                'change' => $isOpen && ! $isDone && $person->can('change', StageMaterial::class)
                    && ($stage->status() === StageStatus::ToDo || $person->can('changeAfterStart', StageMaterial::class)),
                'setDate' => $isOpen && ! $isDone && $person->can('setDate', StageMaterial::class),
                'arrive' => $isOpen && $person->can('arrive', [StageMaterial::class, $stage]),
            ],
        ]];
    }

    /** @return Collection<int, StageMaterial> */
    public function of(Stage $stage): Collection
    {
        $this->load(new Collection([$stage]));
        /** @var Collection<int, StageMaterial> $materials */
        $materials = $stage->getRelation(self::KEY);

        return $materials;
    }
}
