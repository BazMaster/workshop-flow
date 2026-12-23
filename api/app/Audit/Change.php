<?php

declare(strict_types=1);

namespace App\Audit;

/** One changed value. */
final readonly class Change
{
    public function __construct(
        public string $field,
        public ?string $stage,
        public string|int|null $from,
        public string|int|null $to,
    ) {}
}
