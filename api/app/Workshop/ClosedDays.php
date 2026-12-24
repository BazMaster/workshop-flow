<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use App\Scheduling\Day;
use App\Scheduling\WorkCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reads and changes the days when the workshop is closed.
 *
 * Forecasts are not stored, so a change here moves the dates of all orders without touching the orders.
 */
final class ClosedDays
{
    /** @var list<Day>|null */
    private ?array $days = null;

    /** @return list<Day> */
    public function all(): array
    {
        return $this->days ??= array_values(
            ClosedDay::query()->orderBy('day')->get()->map(fn (ClosedDay $closed) => $closed->day)->all(),
        );
    }

    /** Closes every working day from the first to the last one. Weekends and days that are already closed are skipped. */
    public function add(Person $person, Day $from, Day $to, ?string $name): void
    {
        DB::transaction(function () use ($person, $from, $to, $name): void {
            // Two people may close the same day at the same moment. The second one waits here and then sees it closed.
            DB::statement('LOCK TABLE closed_days IN SHARE ROW EXCLUSIVE MODE');
            $this->forget();
            $calendar = new WorkCalendar($this->all());
            $days = [];

            for ($day = $from; ! $day->isAfter($to); $day = $day->plus(1)) {
                if ($calendar->isOpen($day)) {
                    $days[] = $day;
                    (new ClosedDay)->forceFill(['day' => $day, 'name' => $name])->save();
                }
            }

            if ($days === []) {
                throw ValidationException::withMessages(['from' => 'The workshop is already closed then.']);
            }

            ClosedDayChange::write($person, 'closed', $days, $name);
            CalendarChanged::dispatch();
        });

        $this->forget();
    }

    public function remove(Person $person, Day $day): void
    {
        DB::transaction(function () use ($person, $day): void {
            $closed = ClosedDay::query()->where('day', $day->toString())->lockForUpdate()->first();
            abort_if($closed === null, 404, 'This day is not in the list any more.');

            $closed->delete();
            ClosedDayChange::write($person, 'opened', [$day], $closed->name);
            CalendarChanged::dispatch();
        });

        $this->forget();
    }

    /** The next question reads the database again. */
    public function forget(): void
    {
        $this->days = null;
    }
}
