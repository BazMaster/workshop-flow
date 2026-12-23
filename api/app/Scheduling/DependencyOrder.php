<?php

declare(strict_types=1);

namespace App\Scheduling;

use InvalidArgumentException;

/**
 * Sorts stages so that each one comes after everything it depends on.
 */
final class DependencyOrder
{
    /** @var array<int|string, StagePlan> */
    private array $stages = [];

    /** @var array<int|string, StagePlan> */
    private array $sorted = [];

    /**
     * @param  list<StagePlan>  $stages
     */
    private function __construct(array $stages)
    {
        foreach ($stages as $stage) {
            $this->stages[$stage->key] = $stage;
        }
    }

    /**
     * @param  list<StagePlan>  $stages
     * @return list<StagePlan>
     *
     * @throws CircularDependency
     */
    public static function sort(array $stages): array
    {
        $order = new self($stages);

        foreach ($stages as $stage) {
            $order->visit($stage, []);
        }

        return array_values($order->sorted);
    }

    /**
     * Goes back along the dependencies. Meeting a stage that is already on the path means a circle.
     *
     * @param  list<StagePlan>  $path
     */
    private function visit(StagePlan $stage, array $path): void
    {
        if (isset($this->sorted[$stage->key])) {
            return;
        }

        $seenAt = array_search($stage, $path, true);

        if ($seenAt !== false) {
            // The path goes from a stage to what it depends on. People read it in the order of work.
            $circle = array_reverse([...array_slice($path, $seenAt), $stage]);

            throw new CircularDependency(array_map(fn (StagePlan $member) => $member->name, $circle));
        }

        foreach ($stage->dependsOn as $key) {
            $dependency = $this->stages[$key]
                ?? throw new InvalidArgumentException("Stage \"{$stage->name}\" depends on an unknown stage \"{$key}\".");

            $this->visit($dependency, [...$path, $stage]);
        }

        $this->sorted[$stage->key] = $stage;
    }
}
