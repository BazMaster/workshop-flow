<?php

declare(strict_types=1);

namespace App\Materials;

use App\Access\Person;
use App\Orders\AsDay;
use App\Orders\Stage;
use App\Scheduling\Day;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that a stage needs before it can start.
 *
 * @property int $id
 * @property int $stage_id
 * @property string $name
 * @property string|null $quantity
 * @property string|null $unit
 * @property Day|null $expected_on
 * @property Day|null $arrived_on
 * @property int|null $arrived_by
 * @property-read Stage $stage
 * @property-read Person|null $receiver
 */
#[Fillable(['name', 'quantity', 'unit'])]
class StageMaterial extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['quantity' => null, 'unit' => null, 'expected_on' => null, 'arrived_on' => null, 'arrived_by' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expected_on' => AsDay::class, 'arrived_on' => AsDay::class];
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /**
     * Who marked it as arrived.
     *
     * @return BelongsTo<Person, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'arrived_by');
    }

    public function state(Day $today): MaterialState
    {
        return match (true) {
            $this->arrived_on !== null => MaterialState::Arrived,
            $this->expected_on === null => MaterialState::NoDate,
            $today->isAfter($this->expected_on) => MaterialState::Late,
            default => MaterialState::Expected,
        };
    }

    /** The database says "24.000", people say "24". */
    public function shortQuantity(): ?string
    {
        return $this->quantity === null || ! str_contains($this->quantity, '.')
            ? $this->quantity
            : rtrim(rtrim($this->quantity, '0'), '.');
    }

    /** "Hinges, 24 pcs" */
    public function text(): string
    {
        $amount = trim("{$this->shortQuantity()} {$this->unit}");

        return $amount === '' ? $this->name : "{$this->name}, {$amount}";
    }
}
