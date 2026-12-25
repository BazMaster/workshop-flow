<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Team;
use App\Scheduling\Day;
use App\Scheduling\StagePlan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int $position
 * @property string $name
 * @property Team $team
 * @property int $duration_days
 * @property Day|null $not_before
 * @property Day|null $hold_until
 * @property string|null $hold_reason
 * @property int $delay_days
 * @property string|null $delay_reason
 * @property Day|null $started_on
 * @property Day|null $finished_on
 * @property Day|null $baseline_start
 * @property Day|null $baseline_finish
 * @property-read Order $order
 * @property-read Collection<int, Stage> $dependencies
 * @property-read Collection<int, Stage> $dependents
 */
#[Fillable(['position', 'name', 'team', 'duration_days', 'not_before'])]
class Stage extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['delay_days' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'team' => Team::class,
            'not_before' => AsDay::class,
            'hold_until' => AsDay::class,
            'started_on' => AsDay::class,
            'finished_on' => AsDay::class,
            'baseline_start' => AsDay::class,
            'baseline_finish' => AsDay::class,
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Stages that must be done before this one.
     *
     * @return BelongsToMany<Stage, $this>
     */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'stage_dependencies', 'stage_id', 'depends_on_id');
    }

    /**
     * Stages that wait for this one.
     *
     * @return BelongsToMany<Stage, $this>
     */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'stage_dependencies', 'depends_on_id', 'stage_id');
    }

    public function status(): StageStatus
    {
        return match (true) {
            $this->finished_on !== null => StageStatus::Done,
            $this->started_on !== null => StageStatus::InProgress,
            default => StageStatus::ToDo,
        };
    }

    public function isReady(): bool
    {
        return $this->status() === StageStatus::ToDo && $this->unfinishedDependency() === null;
    }

    public function unfinishedDependency(): ?self
    {
        return $this->dependencies->first(fn (Stage $stage) => $stage->status() !== StageStatus::Done);
    }

    /** @param  Day|null  $waitsUntil  the day from which everything the stage needs is there */
    public function toPlan(?Day $waitsUntil = null): StagePlan
    {
        return new StagePlan(
            key: $this->id,
            name: $this->name,
            durationDays: $this->duration_days,
            dependsOn: array_values($this->dependencies->map(fn (Stage $stage) => $stage->id)->all()),
            delayDays: $this->delay_days,
            notBefore: $waitsUntil === null ? $this->not_before : Day::latest($waitsUntil, $this->not_before),
            holdUntil: $this->hold_until,
            startedOn: $this->started_on,
            finishedOn: $this->finished_on,
        );
    }
}
