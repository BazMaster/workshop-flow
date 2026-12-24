<?php

declare(strict_types=1);

namespace App\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A calendar day without time or time zone.
 */
final readonly class Day
{
    private function __construct(private DateTimeImmutable $date) {}

    public static function of(string $value): self
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        // PHP turns 2026-02-31 into 3 March. Comparing the text back catches that.
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("\"{$value}\" is not a day in the form YYYY-MM-DD.");
        }

        return new self($date);
    }

    public static function latest(self $first, ?self ...$others): self
    {
        foreach ($others as $other) {
            if ($other?->isAfter($first)) {
                $first = $other;
            }
        }

        return $first;
    }

    public function plus(int $days): self
    {
        return new self($this->date->modify(sprintf('%+d days', $days)));
    }

    public function isAfter(self $other): bool
    {
        return $this->date > $other->date;
    }

    public function equals(self $other): bool
    {
        return $this->date == $other->date;
    }

    public function isWeekend(): bool
    {
        return (int) $this->date->format('N') >= 6;
    }

    public function toString(): string
    {
        return $this->date->format('Y-m-d');
    }
}
