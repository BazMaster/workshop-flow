<?php

declare(strict_types=1);

namespace App\Files;

use App\Access\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $number
 * @property string $original_name
 * @property string $path
 * @property int $size
 * @property CarbonImmutable $created_at
 * @property-read Person $uploader
 */
#[Fillable(['number', 'original_name', 'path', 'size', 'uploaded_by'])]
class FileVersion extends Model
{
    public const null UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'uploaded_by');
    }
}
