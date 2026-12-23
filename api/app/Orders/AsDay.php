<?php

declare(strict_types=1);

namespace App\Orders;

use App\Scheduling\Day;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns a DATE column into a Day and back.
 *
 * @implements CastsAttributes<Day, Day>
 */
final class AsDay implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Day
    {
        return is_string($value) ? Day::of($value) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value?->toString();
    }
}
