<?php

declare(strict_types=1);

namespace App\Audit;

/** One changed value. */
final readonly class Change
{
    /**
     * @param  string|null  $item  the thing inside the stage that has the field, for example the name of a material
     */
    public function __construct(
        public string $field,
        public ?string $stage,
        public string|int|null $from,
        public string|int|null $to,
        public ?string $item = null,
    ) {}
}
