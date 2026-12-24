<?php

declare(strict_types=1);

namespace App\Access;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Somebody who can sign in.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Role $role
 */
#[Fillable(['name', 'email', 'role', 'password'])]
#[Hidden(['password', 'remember_token'])]
class Person extends Authenticatable
{
    protected $table = 'people';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => Role::class, 'password' => 'hashed'];
    }

    public function isManager(): bool
    {
        return $this->role === Role::Manager;
    }
}
