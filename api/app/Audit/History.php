<?php

declare(strict_types=1);

namespace App\Audit;

use App\Access\Person;
use App\Orders\AsDay;
use App\Orders\Order;
use App\Scheduling\Day;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the history: who changed what and when. A database trigger refuses to update or delete it.
 *
 * @property int $id
 * @property Action $action
 * @property string|null $stage
 * @property string|null $reason
 * @property list<array{field: string, stage: string|null, from: string|int|null, to: string|int|null, item?: string|null}> $changes
 * @property Day|null $forecast_before
 * @property Day|null $forecast_after
 * @property int $order_version
 * @property CarbonImmutable $created_at
 * @property-read Person $person
 */
class History extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'history';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'action' => Action::class,
            'changes' => 'array',
            'forecast_before' => AsDay::class,
            'forecast_after' => AsDay::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public static function write(Order $order, Person $person, Entry $entry, ?Day $forecastBefore, ?Day $forecastAfter): void
    {
        (new self)->forceFill([
            'order_id' => $order->id,
            'person_id' => $person->id,
            'action' => $entry->action,
            'stage' => $entry->stage,
            'reason' => $entry->reason,
            'changes' => $entry->changes,
            'forecast_before' => $forecastBefore,
            'forecast_after' => $forecastAfter,
            'order_version' => $order->version,
        ])->save();
    }
}
