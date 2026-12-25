<?php

declare(strict_types=1);

namespace App\Audit;

use App\Access\Person;
use App\Orders\Order;
use Illuminate\Support\Collection;

/**
 * Builds the JSON of history for one person, without the values that the person may not see.
 */
final class HistoryView
{
    /**
     * @param  Collection<int, History>  $entries
     * @return list<array<string, mixed>>
     */
    public function for(Person $person, Collection $entries): array
    {
        $seesNote = $person->can('seeInternalNote', Order::class);

        return array_values($entries->map(fn (History $entry) => [
            'id' => $entry->id,
            'action' => $entry->action->value,
            'actor' => ['name' => $entry->person->name, 'role' => $entry->person->role->value],
            'stage' => $entry->stage,
            'reason' => $entry->reason,
            'changes' => array_map(function (array $change) use ($seesNote): array {
                $hidden = $change['field'] === 'internalNote' && ! $seesNote;

                return [
                    'field' => $change['field'],
                    'stage' => $change['stage'],
                    ...(isset($change['item']) ? ['item' => $change['item']] : []),
                    'from' => $hidden ? null : $change['from'],
                    'to' => $hidden ? null : $change['to'],
                    'hidden' => $hidden,
                ];
            }, $entry->changes),
            'forecastBefore' => $entry->forecast_before?->toString(),
            'forecastAfter' => $entry->forecast_after?->toString(),
            'orderVersion' => $entry->order_version,
            'createdAt' => $entry->created_at->toIso8601ZuluString(),
        ])->all());
    }
}
