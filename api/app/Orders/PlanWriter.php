<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Audit\Action;
use App\Audit\Change;
use App\Audit\Entry;
use App\Audit\History;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the order form: a new order or a changed plan.
 */
final readonly class PlanWriter
{
    public function __construct(private ChangeOrder $changeOrder, private Forecast $forecast) {}

    public function create(Plan $plan, Person $person): Order
    {
        return DB::transaction(function () use ($plan, $person): Order {
            $order = new Order;
            $this->writeFields($order, $plan);
            $order->save();
            $this->writeStages($order, $plan);

            History::write($order, $person, new Entry(Action::OrderCreated), null, $this->forecast->of($order)?->finish);
            OrderChanged::dispatch($order->id, $order->version);

            return $order;
        });
    }

    public function update(int $orderId, int $seenVersion, Plan $plan, Person $person): Order
    {
        return $this->changeOrder->run($orderId, $person, $seenVersion, function (Order $order) use ($plan): ?Entry {
            if ($order->state() === OrderState::Cancelled) {
                throw ValidationException::withMessages(['order' => 'The order is cancelled. Restore it first.']);
            }

            $places = $order->stages->mapWithKeys(fn (Stage $stage) => [$stage->id => $stage->position + 1])->all();
            $before = $this->snapshot($order, $places);
            $this->writeFields($order, $plan);
            $order->save();
            $this->writeStages($order, $plan);
            $changes = $this->difference($before, $this->snapshot($order, $places));

            return $changes === [] ? null : new Entry(Action::OrderUpdated, changes: $changes);
        });
    }

    private function writeFields(Order $order, Plan $plan): void
    {
        $order->fill([
            'title' => $plan->title,
            'customer' => $plan->customer,
            'customer_contact' => $plan->customerContact,
            'internal_note' => $plan->internalNote,
            'start_date' => $plan->startDate,
            'due_date' => $plan->dueDate,
        ]);
    }

    private function writeStages(Order $order, Plan $plan): void
    {
        $order->load('stages.dependencies');
        $existing = $order->stages->keyBy(fn (Stage $stage) => (string) $stage->id);

        /** @var array<string, Stage> $saved */
        $saved = [];

        foreach ($plan->stages as $index => $planned) {
            $stage = $existing->get($planned->key) ?? new Stage;

            if (! $stage->exists && ctype_digit($planned->key)) {
                throw ValidationException::withMessages(["stages.{$index}.key" => 'This stage does not belong to the order.']);
            }

            $this->checkLocks($stage, $planned, $index);

            $stage->fill([
                'position' => $index,
                'name' => $planned->name,
                'team' => $planned->team,
                'duration_days' => $planned->durationDays,
                'not_before' => $planned->notBefore,
            ]);
            $order->stages()->save($stage);
            $saved[$planned->key] = $stage;
        }

        foreach ($existing->diffKeys($saved) as $removed) {
            if ($removed->status() !== StageStatus::ToDo) {
                throw ValidationException::withMessages(['stages' => "{$removed->name} has already started and cannot be removed."]);
            }

            $removed->delete();
        }

        foreach ($plan->stages as $planned) {
            $saved[$planned->key]->dependencies()->sync(array_map(fn (string $key) => $saved[$key]->id, $planned->dependsOn));
        }

        $order->load('stages.dependencies');
        $this->saveBaselines($order);
    }

    /** Work that has started really happened, so the plan must not change it afterwards. */
    private function checkLocks(Stage $stage, PlanStage $planned, int $index): void
    {
        if ($stage->status() === StageStatus::ToDo) {
            return;
        }

        $dependsOn = $stage->dependencies->map(fn (Stage $dependency) => (string) $dependency->id)->all();
        $same = $stage->name === $planned->name
            && $stage->team === $planned->team
            && $stage->not_before?->toString() === $planned->notBefore?->toString()
            && array_diff($dependsOn, $planned->dependsOn) === []
            && array_diff($planned->dependsOn, $dependsOn) === [];

        if ($stage->status() === StageStatus::Done && (! $same || $stage->duration_days !== $planned->durationDays)) {
            throw ValidationException::withMessages(["stages.{$index}.name" => "{$stage->name} is done and cannot be changed."]);
        }

        if (! $same) {
            throw ValidationException::withMessages(["stages.{$index}.name" => "{$stage->name} is in progress. Only its number of days can be changed."]);
        }
    }

    /** The baseline is written once, when the stage is added. */
    private function saveBaselines(Order $order): void
    {
        $schedule = $this->forecast->of($order);

        foreach ($order->stages as $stage) {
            if ($stage->baseline_finish === null && $schedule !== null) {
                $stage->baseline_start = $schedule->stages[$stage->id]->start;
                $stage->baseline_finish = $schedule->stages[$stage->id]->finish;
                $stage->save();
            }
        }
    }

    /**
     * The values of the plan before or after a change, by stage id. 0 is the order itself.
     *
     * "id" values are compared, "text" is what history shows. Two stages may have the same name,
     * so a comparison of names would miss a real change.
     *
     * @param  array<int, int>  $places  see label()
     * @return array<int, array{name: string|null, fields: array<string, array{id: mixed, text: string|int|null}>}>
     */
    private function snapshot(Order $order, array $places): array
    {
        $plain = fn (string|int|null $value) => ['id' => $value, 'text' => $value];
        $list = fn (Collection $stages) => [
            'id' => $stages->map(fn (Stage $stage) => $stage->id)->values()->all(),
            'text' => $stages->map(fn (Stage $stage) => $this->label($stage, $order, $places))->implode(', ') ?: null,
        ];

        $snapshot = [0 => ['name' => null, 'fields' => [
            'title' => $plain($order->title),
            'customer' => $plain($order->customer),
            'customerContact' => $plain($order->customer_contact),
            'internalNote' => $plain($order->internal_note),
            'startDate' => $plain($order->start_date->toString()),
            'dueDate' => $plain($order->due_date->toString()),
            'stageOrder' => $list($order->stages),
        ]]];

        foreach ($order->stages as $stage) {
            $snapshot[$stage->id] = ['name' => $this->label($stage, $order, $places), 'fields' => [
                'name' => $plain($stage->name),
                'team' => $plain($stage->team->value),
                'durationDays' => $plain($stage->duration_days),
                'notBefore' => $plain($stage->not_before?->toString()),
                'dependsOn' => $list($stage->dependencies->sortBy('id')),
            ]];
        }

        return $snapshot;
    }

    /**
     * The name, with the place in the plan if another stage has the same name: "Panel (stage 2)".
     *
     * @param  array<int, int>  $places  places before the change, by stage id, so that a moved stage keeps its label
     */
    private function label(Stage $stage, Order $order, array $places): string
    {
        $isUnique = $order->stages->where('name', $stage->name)->count() === 1;

        $place = $places[$stage->id] ?? $stage->position + 1;

        return $isUnique ? $stage->name : "{$stage->name} (stage {$place})";
    }

    /**
     * @param  array<int, array{name: string|null, fields: array<string, array{id: mixed, text: string|int|null}>}>  $before
     * @param  array<int, array{name: string|null, fields: array<string, array{id: mixed, text: string|int|null}>}>  $after
     * @return list<Change>
     */
    private function difference(array $before, array $after): array
    {
        $changes = [];

        foreach (array_diff_key($before, $after) as $removed) {
            $changes[] = new Change('stage', $removed['name'], $removed['name'], null);
        }

        foreach ($after as $id => ['name' => $name, 'fields' => $fields]) {
            if (! isset($before[$id])) {
                $changes[] = new Change('stage', $name, null, $name);

                continue;
            }

            foreach ($fields as $field => $value) {
                $old = $before[$id]['fields'][$field];

                $isDifferent = $field === 'stageOrder'
                    ? $this->isReordered($before, $after)
                    : $old['id'] !== $value['id'];

                if ($isDifferent) {
                    $changes[] = new Change($field, $before[$id]['name'], $old['text'], $value['text']);
                }
            }
        }

        return $changes;
    }

    /**
     * Adding or removing a stage also changes the list. Only a move of stages that stay is a new order.
     *
     * @param  array<int, mixed>  $before
     * @param  array<int, mixed>  $after
     */
    private function isReordered(array $before, array $after): bool
    {
        return array_keys(array_intersect_key($before, $after)) !== array_keys(array_intersect_key($after, $before));
    }
}
