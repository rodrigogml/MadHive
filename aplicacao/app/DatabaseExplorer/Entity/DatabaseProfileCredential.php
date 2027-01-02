<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Entity;

use Illuminate\Database\Eloquent\Model;

/** Credencial de retenção opcional, cifrada com a chave da aplicação e excluída junto com o perfil. */
final class DatabaseProfileCredential extends Model
{
    protected $primaryKey = 'profile_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['secret'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted'];
    }
}
