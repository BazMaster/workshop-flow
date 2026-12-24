<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Team;
use App\Scheduling\CircularDependency;
use App\Scheduling\Day;
use App\Scheduling\DependencyOrder;
use App\Workshop\Workshop;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The whole order form, checked.
 */
final readonly class Plan
{
    private const int MAX_STAGES = 40;

    /**
     * @param  list<PlanStage>  $stages
     */
    private function __construct(
        public string $title,
        public string $customer,
        public ?string $customerContact,
        public ?string $internalNote,
        public Day $startDate,
        public Day $dueDate,
        public array $stages,
    ) {}

    /**
     * @throws ValidationException
     */
    public static function from(Request $request, Workshop $workshop, ?Order $current = null): self
    {
        $day = $workshop->dayRules($current === null ? [] : [
            $current->start_date->toString(),
            $current->due_date->toString(),
        ]);

        self::checkSize($request->input('stages'));

        /**
         * @var array{title: string, customer: string, customerContact?: string|null, internalNote?: string|null, startDate: string, dueDate: string, stages: list<array{key: string, name: string, team: string, durationDays: int|string, notBefore?: string|null, dependsOn?: list<string>}>} $input
         */
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'customer' => ['required', 'string', 'max:200'],
            'customerContact' => ['nullable', 'string', 'max:500'],
            'internalNote' => ['nullable', 'string', 'max:2000'],
            'startDate' => ['required', ...$day],
            'dueDate' => ['required', ...$day, ...(is_string($request->input('startDate')) ? ['after_or_equal:startDate'] : [])],
            'stages' => ['required', 'list'],
            'stages.*' => ['array'],
            'stages.*.key' => ['required', 'string', 'max:40', 'distinct:strict'],
            'stages.*.name' => ['required', 'string', 'max:120'],
            'stages.*.team' => ['required', Rule::enum(Team::class)],
            'stages.*.durationDays' => ['required', 'integer', 'between:1,365'],
            'stages.*.notBefore' => ['nullable', ...$day],
            'stages.*.dependsOn' => ['array', 'list'],
            'stages.*.dependsOn.*' => ['required', 'string'],
        ], attributes: [
            'dueDate' => 'due date',
            'startDate' => 'start date',
            'stages.*.name' => 'stage name',
            'stages.*.team' => 'team',
            'stages.*.durationDays' => 'number of days',
            'stages.*.notBefore' => '"not before" date',
        ]);

        $plan = new self(
            title: $input['title'],
            customer: $input['customer'],
            customerContact: $input['customerContact'] ?? null,
            internalNote: $input['internalNote'] ?? null,
            startDate: Day::of($input['startDate']),
            dueDate: Day::of($input['dueDate']),
            stages: array_map(fn (array $stage) => new PlanStage(
                key: $stage['key'],
                name: $stage['name'],
                team: Team::from($stage['team']),
                durationDays: (int) $stage['durationDays'],
                notBefore: isset($stage['notBefore']) ? Day::of($stage['notBefore']) : null,
                dependsOn: array_values(array_unique($stage['dependsOn'] ?? [])),
            ), $input['stages']),
        );
        $plan->checkDependencies();

        return $plan;
    }

    /**
     * The validator checks every item before it counts them, which takes many seconds for a huge list.
     *
     * @throws ValidationException
     */
    private static function checkSize(mixed $stages): void
    {
        if (! is_array($stages)) {
            return;
        }

        $tooMany = count($stages) > self::MAX_STAGES;

        foreach ($tooMany ? [] : $stages as $stage) {
            $dependsOn = is_array($stage) ? $stage['dependsOn'] ?? [] : [];
            $tooMany = $tooMany || (is_array($dependsOn) && count($dependsOn) > self::MAX_STAGES);
        }

        if ($tooMany) {
            throw ValidationException::withMessages(['stages' => 'A plan can have at most '.self::MAX_STAGES.' stages.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function checkDependencies(): void
    {
        $keys = array_map(fn (PlanStage $stage) => $stage->key, $this->stages);

        foreach ($this->stages as $index => $stage) {
            if (array_diff($stage->dependsOn, $keys) !== []) {
                throw ValidationException::withMessages([
                    "stages.{$index}.dependsOn" => "{$stage->name} waits for a stage that is not in the plan.",
                ]);
            }
        }

        try {
            DependencyOrder::sort(array_map(fn (PlanStage $stage) => $stage->toStagePlan(), $this->stages));
        } catch (CircularDependency $circle) {
            throw ValidationException::withMessages(['stages' => $circle->getMessage()]);
        }
    }
}
