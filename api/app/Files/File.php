<?php

declare(strict_types=1);

namespace App\Files;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A document of an order, for example a drawing. The content is in its versions.
 *
 * @property int $id
 * @property int $order_id
 * @property string $name
 * @property-read Collection<int, FileVersion> $versions
 */
#[Fillable(['name'])]
class File extends Model
{
    /**
     * Newest first.
     *
     * @return HasMany<FileVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(FileVersion::class)->orderByDesc('number');
    }
}
