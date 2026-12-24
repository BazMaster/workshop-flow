<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use App\Scheduling\Day;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who closed or opened which days. Like the history of orders, a database trigger refuses to update or delete it.
 *
 * @property int $id
 * @property string $action "closed" or "opened"
 * @property list<string> $days
 * @property string|null $name
 * @property CarbonImmutable $created_at
 * @property-read Person|null $person  null for days that came from the settings of v0.1
 */
class ClosedDayChange extends Model
{
    public const null UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['days' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @param  'closed'|'opened'  $action
     * @param  list<Day>  $days
     */
    public static function write(Person $person, string $action, array $days, ?string $name): void
    {
        (new self)->forceFill([
            'person_id' => $person->id,
            'action' => $action,
            'days' => array_map(fn (Day $day) => $day->toString(), $days),
            'name' => $name,
        ])->save();
    }
}
