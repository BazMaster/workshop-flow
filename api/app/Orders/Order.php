<?php

declare(strict_types=1);

namespace App\Orders;

use App\Files\File;
use App\Scheduling\Day;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string $customer
 * @property string|null $customer_contact
 * @property string|null $internal_note
 * @property Day $start_date
 * @property Day $due_date
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $version
 * @property-read Collection<int, Stage> $stages
 * @property-read Collection<int, File> $files
 */
#[Fillable(['title', 'customer', 'customer_contact', 'internal_note', 'start_date', 'due_date'])]
class Order extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['version' => 1];

    /** Everything that OrderView needs, to load in a few queries. */
    public const array DETAILS = ['stages.dependencies', 'files.versions.uploader'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => AsDay::class,
            'due_date' => AsDay::class,
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Stage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class)->orderBy('position');
    }

    /** @return HasMany<File, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(File::class)->orderBy('id');
    }

    /** The number that people use: WF-1001. */
    public function number(): string
    {
        return 'WF-'.(1000 + $this->id);
    }

    public function state(): OrderState
    {
        return match (true) {
            $this->cancelled_at !== null => OrderState::Cancelled,
            $this->completed_at !== null => OrderState::Completed,
            default => OrderState::Active,
        };
    }
}
