<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Files\File;
use App\Files\FileVersion;
use App\Scheduling\Schedule;
use App\Scheduling\WorkCalendar;
use App\Workshop\Workshop;

/**
 * Builds the JSON of an order for one person. The form is described in docs/api.md.
 */
final readonly class OrderView
{
    public function __construct(private Forecast $forecast, private Workshop $workshop) {}

    /** @return array<string, mixed> */
    public function for(Person $person, Order $order): array
    {
        $this->forecast->load([$order]);
        $schedule = $this->forecast->of($order);
        $calendar = $this->workshop->calendar();
        $cancelled = $order->state() === OrderState::Cancelled;

        return [
            'id' => $order->id,
            'number' => $order->number(),
            'title' => $order->title,
            'customer' => $order->customer,
            'customerContact' => $order->customer_contact,
            ...($person->can('seeInternalNote', $order) ? ['internalNote' => $order->internal_note] : []),
            'startDate' => $order->start_date->toString(),
            'dueDate' => $order->due_date->toString(),
            'state' => $order->state()->value,
            'cancelReason' => $order->cancel_reason,
            'version' => $order->version,
            'forecast' => $schedule === null ? null : [
                'finish' => $schedule->finish->toString(),
                'lateDays' => $calendar->daysLate($order->due_date, $schedule->finish),
            ],
            'forecastConfirmed' => $this->forecast->isConfirmed($order),
            'stages' => $order->stages->map(fn (Stage $stage) => $this->stage($person, $order, $stage, $schedule, $calendar))->all(),
            'files' => $order->files->map($this->file(...))->all(),
            'can' => [
                'edit' => ! $cancelled && $person->can('update', $order),
                'cancel' => $order->state() === OrderState::Active && $person->can('cancel', $order),
                'restore' => $cancelled && $person->can('cancel', $order),
                'upload' => ! $cancelled && $person->can('upload', $order),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function stage(Person $person, Order $order, Stage $stage, ?Schedule $schedule, WorkCalendar $calendar): array
    {
        $dates = $schedule?->stages[$stage->id] ?? null;
        $finish = $dates->finish ?? $stage->finished_on;
        $status = $stage->status();
        $works = $schedule !== null && $person->can('work', $stage);

        return [
            'id' => $stage->id,
            'name' => $stage->name,
            'team' => $stage->team->value,
            'status' => $status->value,
            'ready' => $stage->isReady(),
            'durationDays' => $stage->duration_days,
            'delayDays' => $stage->delay_days,
            'delayReason' => $stage->delay_reason,
            'notBefore' => $stage->not_before?->toString(),
            'holdUntil' => $stage->hold_until?->toString(),
            'holdReason' => $stage->hold_reason,
            'dependsOn' => array_values($stage->dependencies->map(fn (Stage $other) => $other->id)->all()),
            'start' => ($dates->start ?? $stage->started_on)?->toString(),
            'finish' => $finish?->toString(),
            'baselineStart' => $stage->baseline_start?->toString(),
            'baselineFinish' => $stage->baseline_finish?->toString(),
            'movedDays' => $finish === null || $stage->baseline_finish === null
                ? 0
                : $calendar->workingDaysBetween($stage->baseline_finish, $finish),
            'can' => [
                'start' => $works && $stage->isReady(),
                'finish' => $works && $status === StageStatus::InProgress,
                'delay' => $works && $status === StageStatus::InProgress,
                'hold' => $works && $status === StageStatus::ToDo,
                'stepBack' => $schedule !== null && $status !== StageStatus::ToDo && $person->can('stepBack', $stage),
                'correctDates' => $schedule !== null && $status !== StageStatus::ToDo && $person->can('correctDates', $stage),
            ],
            ...$this->forecast->describeNeeds($person, $order, $stage),
        ];
    }

    /** @return array<string, mixed> */
    private function file(File $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->name,
            'versions' => $file->versions->map(fn (FileVersion $version) => [
                'id' => $version->id,
                'number' => $version->number,
                'originalName' => $version->original_name,
                'size' => $version->size,
                'uploadedBy' => $version->uploader->name,
                'createdAt' => $version->created_at->toIso8601ZuluString(),
            ])->all(),
        ];
    }
}
