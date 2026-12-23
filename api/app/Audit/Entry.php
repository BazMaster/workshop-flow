<?php

declare(strict_types=1);

namespace App\Audit;

/** What a change of an order wants to tell the history. */
final readonly class Entry
{
    /**
     * @param  list<Change>  $changes
     */
    public function __construct(
        public Action $action,
        public ?string $stage = null,
        public ?string $reason = null,
        public array $changes = [],
    ) {}
}
