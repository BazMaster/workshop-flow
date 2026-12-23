<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Audit\Action;
use App\Audit\Change;
use App\Audit\Entry;
use App\Scheduling\Day;
use App\Workshop\Workshop;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * What people do with a stage every day. The rules are described in docs/domain.md.
 */
final readonly class StageWork
{
    public function __construct(private ChangeOrder $changeOrder, private Workshop $workshop) {}

    public function start(Stage $stage, Person $person, int $seenVersion): Order
    {
        return $this->change($stage, $person, $seenVersion, function (Stage $stage): Entry {
            $this->require($stage->status() === StageStatus::ToDo, "{$stage->name} has already started.");
            $waitsFor = $stage->unfinishedDependency();
            $this->require($waitsFor === null, "{$stage->name} cannot start: {$waitsFor?->name} is not done yet.");

            $changes = $stage->hold_until === null ? [] : [
                new Change('holdUntil', $stage->name, $stage->hold_until->toString(), null),
            ];

            $stage->started_on = $this->workshop->today();
            $stage->hold_until = null;
            $stage->hold_reason = null;

            return new Entry(Action::StageStarted, $stage->name, changes: $changes);
        });
    }

    public function finish(Stage $stage, Person $person, int $seenVersion): Order
    {
        return $this->change($stage, $person, $seenVersion, function (Stage $stage): Entry {
            $this->require($stage->status() === StageStatus::InProgress, "{$stage->name} is not in progress.");

            // max: the clock of the server or the time zone setting may have moved back since the start.
            $stage->finished_on = Day::latest($this->workshop->today(), $stage->started_on);

            return new Entry(Action::StageFinished, $stage->name);
        });
    }

    /** Undoes a wrong tap: done → in progress → to do. */
    public function stepBack(Stage $stage, Person $person, int $seenVersion, string $reason): Order
    {
        return $this->change($stage, $person, $seenVersion, function (Stage $stage) use ($reason): Entry {
            $this->require($stage->status() !== StageStatus::ToDo, "{$stage->name} has not started.");
            $started = $stage->dependents->first(fn (Stage $next) => $next->status() !== StageStatus::ToDo);
            $this->require($started === null, "{$started?->name} has already started after {$stage->name}. Move it back first.");

            $from = $stage->status();
            $delay = $stage->delay_days;

            if ($from === StageStatus::Done) {
                $stage->finished_on = null;
            } else {
                $stage->started_on = null;
                $stage->delay_days = 0;
                $stage->delay_reason = null;
            }

            return new Entry(Action::StageSteppedBack, $stage->name, $reason, [
                new Change('status', $stage->name, $from->value, $stage->status()->value),
                ...($stage->delay_days === $delay ? [] : [new Change('delayDays', $stage->name, $delay, 0)]),
            ]);
        });
    }

    /** The number replaces the earlier one. Zero removes the delay. */
    public function delay(Stage $stage, Person $person, int $seenVersion, int $days, ?string $reason): Order
    {
        return $this->change($stage, $person, $seenVersion, function (Stage $stage) use ($days, $reason): ?Entry {
            $this->require(
                $stage->status() === StageStatus::InProgress,
                "{$stage->name} is not in progress. A delay is for work that has started; before that, put the stage on hold.",
            );

            $before = $stage->delay_days;
            $reason = $days === 0 ? null : $reason;

            if ($before === $days && $stage->delay_reason === $reason) {
                return null;
            }

            $stage->delay_days = $days;
            $stage->delay_reason = $reason;

            return new Entry(Action::StageDelayed, $stage->name, $reason, [
                new Change('delayDays', $stage->name, $before, $days),
            ]);
        });
    }

    /** "Cannot start before this day." Null removes the hold. */
    public function hold(Stage $stage, Person $person, int $seenVersion, ?Day $until, ?string $reason): Order
    {
        return $this->change($stage, $person, $seenVersion, function (Stage $stage) use ($until, $reason): ?Entry {
            $this->require($stage->status() === StageStatus::ToDo, "{$stage->name} has already started. Report a delay instead.");
            $this->require($until === null || ! $this->workshop->today()->isAfter($until), 'The date is in the past.');

            $before = $stage->hold_until?->toString();
            $reason = $until === null ? null : $reason;

            if ($before === $until?->toString() && $stage->hold_reason === $reason) {
                return null;
            }

            $stage->hold_until = $until;
            $stage->hold_reason = $reason;

            return new Entry(Action::StageHeld, $stage->name, $reason, [
                new Change('holdUntil', $stage->name, $before, $until?->toString()),
            ]);
        });
    }

    /**
     * @param  Closure(Stage): (Entry|null)  $change
     */
    private function change(Stage $stage, Person $person, int $seenVersion, Closure $change): Order
    {
        return $this->changeOrder->run($stage->order_id, $person, $seenVersion, function (Order $order) use ($stage, $change): ?Entry {
            $this->require($order->state() !== OrderState::Cancelled, 'The order is cancelled.');

            // Read again: the stage in the request was loaded before the order was locked.
            $locked = $order->stages->firstOrFail('id', $stage->id);
            $locked->load('dependents');
            $entry = $change($locked);
            $locked->save();

            return $entry;
        });
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['stage' => $message]);
        }
    }
}
