<?php

declare(strict_types=1);

namespace App\Materials;

/** Materials of one order in a request about several orders. */
final readonly class MaterialsOfOrder
{
    /**
     * @param  int  $seenVersion  the version of the order that the person was looking at
     * @param  list<int>  $materialIds
     */
    public function __construct(public int $orderId, public int $seenVersion, public array $materialIds) {}
}
