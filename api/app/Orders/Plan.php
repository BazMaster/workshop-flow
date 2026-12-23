<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Team;
use App\Scheduling\CircularDependency;
use App\Scheduling\Day;
use App\Scheduling\DependencyOrder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The whole order form, checked.
 */
final readonly class Plan
{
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
    public static function from(Request $request): self
    {
        $day = ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];

        /**
         * @var array{title: string, customer: string, customerContact?: string|null, internalNote?: string|null, startDate: string, dueDate: string, stages: list<array{key: string, name: string, team: string, durationDays: int|string, notBefore?: string|null, dependsOn?: list<string>}>} $input
         */
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'customer' => ['required', 'string', 'max:200'],
            'customerContact' => ['nullable', 'string', 'max:500'],
            'internalNote' => ['nullable', 'string', 'max:2000'],
            'startDate' => ['required', ...$day],
            'dueDate' => ['required', ...$day, 'after_or_equal:startDate'],
            'stages' => ['required', 'list', 'max:40'],
            'stages.*' => ['array'],
            'stages.*.key' => ['required', 'string', 'max:40', 'distinct:strict'],
            'stages.*.name' => ['required', 'string', 'max:120'],
            'stages.*.team' => ['required', Rule::enum(Team::class)],
            'stages.*.durationDays' => ['required', 'integer', 'between:1,365'],
            'stages.*.notBefore' => ['nullable', ...$day],
            'stages.*.dependsOn' => ['array', 'list', 'max:40'],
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
