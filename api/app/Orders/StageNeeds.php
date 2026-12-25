<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Support\Collection;

/**
 * What a stage waits for besides the stages before it.
 *
 * Orders ask, a module answers. Without a module nothing is needed. Only Forecast uses this interface.
 */
#[Bind(NoStageNeeds::class)]
interface StageNeeds
{
    /**
     * Reads everything about these stages at once, so a board of many orders does not ask for each stage.
     *
     * @param  Collection<int, Stage>  $stages
     */
    public function load(Collection $stages): void;

    public function waitOf(Stage $stage): Wait;

    /**
     * What the module adds to the JSON of the stage for this person.
     *
     * @return array<string, mixed>
     */
    public function describe(Person $person, Order $order, Stage $stage): array;
}
