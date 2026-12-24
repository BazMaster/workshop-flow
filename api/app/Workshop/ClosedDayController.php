<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use App\Scheduling\Day;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ClosedDayController
{
    /** A long summer break fits. A wrong month does not close the workshop for a year. */
    private const int MAX_CALENDAR_DAYS = 62;

    private const int SHOWN_CHANGES = 50;

    public function __construct(private readonly ClosedDays $closedDays, private readonly Workshop $workshop) {}

    public function index(#[CurrentUser] Person $person): JsonResponse
    {
        return $this->answer($person);
    }

    public function store(Request $request, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('change', ClosedDay::class);
        $rules = $this->workshop->dayRules();
        $request->validate([
            'from' => ['required', ...$rules],
            'to' => ['required', ...$rules],
            'name' => ['nullable', 'string', 'max:120'],
        ], attributes: ['from' => 'first day', 'to' => 'last day']);

        $from = Day::of($request->string('from')->toString());
        $to = Day::of($request->string('to')->toString());

        if ($from->isAfter($to)) {
            throw ValidationException::withMessages(['to' => 'The last day is before the first day.']);
        }

        if ($to->isAfter($from->plus(self::MAX_CALENDAR_DAYS - 1))) {
            throw ValidationException::withMessages(['to' => 'Close at most '.self::MAX_CALENDAR_DAYS.' days at once.']);
        }

        $this->closedDays->add($person, $from, $to, $request->filled('name') ? $request->string('name')->toString() : null);

        return $this->answer($person, 201);
    }

    public function destroy(string $day, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('change', ClosedDay::class);

        try {
            $this->closedDays->remove($person, Day::of($day));
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return $this->answer($person);
    }

    private function answer(Person $person, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => [
            'days' => ClosedDay::query()->orderBy('day')->get()->map(fn (ClosedDay $closed) => [
                'day' => $closed->day->toString(),
                'name' => $closed->name,
            ]),
            'changes' => ClosedDayChange::query()->with('person')->latest('id')->limit(self::SHOWN_CHANGES)->get()->map(fn (ClosedDayChange $change) => [
                'id' => $change->id,
                'action' => $change->action,
                'actor' => $change->person?->name,
                'days' => $change->days,
                'name' => $change->name,
                'createdAt' => $change->created_at->toIso8601ZuluString(),
            ]),
            'can' => ['edit' => $person->can('change', ClosedDay::class)],
        ]], $status);
    }
}
