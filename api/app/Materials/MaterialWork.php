<?php

declare(strict_types=1);

namespace App\Materials;

use App\Access\Person;
use App\Audit\Action;
use App\Audit\Change;
use App\Audit\Entry;
use App\Orders\ChangeOrder;
use App\Orders\Order;
use App\Orders\OrderState;
use App\Orders\Stage;
use App\Orders\StageStatus;
use App\Scheduling\Day;
use App\Workshop\Workshop;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What people do with materials. The rules are described in docs/domain.md.
 *
 * Every change is a change of the order, so it goes through ChangeOrder like all others.
 */
final readonly class MaterialWork
{
    private const int MAX_PER_STAGE = 100;

    public function __construct(private ChangeOrder $changeOrder, private Workshop $workshop) {}

    /**
     * @param  list<array{name: string, quantity: string|null, unit: string|null}>  $items
     */
    public function add(Stage $stage, Person $person, int $seenVersion, array $items): Order
    {
        return $this->changeOrder->run($stage->order_id, $person, $seenVersion, function (Order $order) use ($stage, $person, $items): Entry {
            $stage = $this->changeableStage($order, $stage->id, $person);
            $count = StageMaterial::query()->where('stage_id', $stage->id)->count() + count($items);
            $this->require($count <= self::MAX_PER_STAGE, 'A stage can have at most '.self::MAX_PER_STAGE.' materials.', 'items');

            $changes = [];

            foreach ($items as $item) {
                $material = new StageMaterial($item);
                $material->stage_id = $stage->id;
                $material->save();
                $changes[] = new Change('material', $stage->name, null, $material->text());
            }

            return new Entry(Action::MaterialsAdded, $stage->name, changes: $changes);
        });
    }

    /**
     * @param  array{name: string, quantity: string|null, unit: string|null}  $new
     */
    public function change(StageMaterial $material, Person $person, int $seenVersion, array $new): Order
    {
        return $this->changeOne($material, $person, $seenVersion, function (Stage $stage, StageMaterial $material) use ($new): ?Entry {
            $values = fn () => [$material->name, $material->shortQuantity(), $material->unit];
            [$before, $old] = [$material->text(), $values()];
            $material->fill($new);

            if ($values() === $old) {
                return null;
            }

            $material->save();

            return new Entry(Action::MaterialChanged, $stage->name, changes: [
                new Change('material', $stage->name, $before, $material->text()),
            ]);
        });
    }

    public function remove(StageMaterial $material, Person $person, int $seenVersion): Order
    {
        return $this->changeOne($material, $person, $seenVersion, function (Stage $stage, StageMaterial $material): Entry {
            $material->delete();

            return new Entry(Action::MaterialRemoved, $stage->name, changes: [
                new Change('material', $stage->name, $material->text(), null),
            ]);
        });
    }

    /**
     * Sets the first day on which the materials can be used. Null means that nobody knows it.
     *
     * @param  list<MaterialsOfOrder>  $groups
     * @return list<Order>
     */
    public function expect(array $groups, Person $person, ?Day $on): array
    {
        return $this->changeMany($groups, $person, Action::MaterialsExpected, function (Stage $stage, StageMaterial $material) use ($on): ?Change {
            $before = $material->expected_on?->toString();
            $this->require($stage->status() !== StageStatus::Done, "{$stage->name} is done, so its materials cannot be changed.");
            $this->require($material->arrived_on === null, "{$material->name} is already here.");

            if ($before === $on?->toString()) {
                return null;
            }

            $this->require($on === null || ! $this->workshop->today()->isAfter($on), 'The date is in the past.', 'expectedOn');
            $material->expected_on = $on;

            return new Change('expectedOn', $stage->name, $before, $on?->toString(), $material->name);
        });
    }

    /**
     * Marks the materials as arrived today, or takes the mark back. What is already so stays as it is.
     *
     * @param  list<MaterialsOfOrder>  $groups
     * @return list<Order>
     */
    public function arrive(array $groups, Person $person, bool $arrived): array
    {
        $action = $arrived ? Action::MaterialsArrived : Action::MaterialsArrivalUndone;

        return $this->changeMany($groups, $person, $action, function (Stage $stage, StageMaterial $material) use ($person, $arrived): ?Change {
            if (($material->arrived_on !== null) === $arrived) {
                return null;
            }

            $before = $material->arrived_on?->toString();
            $material->arrived_on = $arrived ? $this->workshop->today() : null;
            $material->arrived_by = $arrived ? $person->id : null;

            return new Change('arrivedOn', $stage->name, $before, $material->arrived_on?->toString(), $material->name);
        });
    }

    /**
     * One delivery may be for several orders. All of them change, or none.
     *
     * @param  list<MaterialsOfOrder>  $groups
     * @param  Closure(Stage, StageMaterial): (Change|null)  $change
     * @return list<Order>
     */
    private function changeMany(array $groups, Person $person, Action $action, Closure $change): array
    {
        // Always from the lowest number: two people with the same orders wait for each other in one direction, never in a circle.
        usort($groups, fn (MaterialsOfOrder $a, MaterialsOfOrder $b) => $a->orderId <=> $b->orderId);

        return DB::transaction(fn (): array => array_map(
            fn (MaterialsOfOrder $group) => $this->changeOrder->run(
                $group->orderId,
                $person,
                $group->seenVersion,
                fn (Order $order) => $this->changeGroup($order, $group, $action, $change),
            ),
            $groups,
        ));
    }

    /**
     * @param  Closure(Stage, StageMaterial): (Change|null)  $change
     */
    private function changeGroup(Order $order, MaterialsOfOrder $group, Action $action, Closure $change): ?Entry
    {
        $this->requireNotCancelled($order);
        $stages = $order->stages->keyBy('id');
        $materials = StageMaterial::query()->whereKey($group->materialIds)->whereIn('stage_id', $stages->keys())->orderBy('id')->get();
        $this->require($materials->count() === count($group->materialIds), "Some of these materials are not in {$order->number()}.", 'orders');

        $changes = [];

        foreach ($materials as $material) {
            $entry = $change($stages->findOrFail($material->stage_id), $material);

            if ($entry !== null) {
                $material->save();
                $changes[] = $entry;
            }
        }

        if ($changes === []) {
            return null;
        }

        $names = (new Collection($changes))->map(fn (Change $change) => $change->stage)->unique();

        return new Entry($action, $names->count() === 1 ? $names->first() : null, changes: $changes);
    }

    /**
     * @param  Closure(Stage, StageMaterial): (Entry|null)  $change
     */
    private function changeOne(StageMaterial $material, Person $person, int $seenVersion, Closure $change): Order
    {
        return $this->changeOrder->run($material->stage->order_id, $person, $seenVersion, function (Order $order) use ($material, $person, $change): ?Entry {
            $stage = $this->changeableStage($order, $material->stage_id, $person);

            // Read again: the material in the request was loaded before the order was locked.
            return $change($stage, StageMaterial::query()->findOrFail($material->id));
        });
    }

    private function changeableStage(Order $order, int $stageId, Person $person): Stage
    {
        $this->requireNotCancelled($order);
        $stage = $order->stages->firstOrFail('id', $stageId);
        $this->require($stage->status() !== StageStatus::Done, "{$stage->name} is done, so its materials cannot be changed.");
        $this->require(
            $stage->status() === StageStatus::ToDo || $person->can('changeAfterStart', StageMaterial::class),
            "{$stage->name} has already started. Only a manager can change its materials now.",
        );

        return $stage;
    }

    private function requireNotCancelled(Order $order): void
    {
        $this->require($order->state() !== OrderState::Cancelled, "{$order->number()} is cancelled.");
    }

    private function require(bool $condition, string $message, string $field = 'material'): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
