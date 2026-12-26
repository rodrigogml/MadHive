<?php

declare(strict_types=1);

namespace App\Access\Entity;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/** Conta local do MadHive. A senha e o token de acesso persistente ficam fora da representação pública. */
final class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: static fn (string $email) => Str::lower(trim($email)));
    }
}
