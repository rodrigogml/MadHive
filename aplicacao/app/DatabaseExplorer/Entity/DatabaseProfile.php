<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Entity;

use App\Project\Entity\Project;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Um destino de leitura pertence a uma conta. Vincular projetos não transfere sua propriedade. */
final class DatabaseProfile extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'environment', 'engine', 'host', 'port', 'user', 'database', 'tls'];

    protected $attributes = ['revision' => 1];

    protected $hidden = ['credential', 'user_id'];

    protected function casts(): array
    {
        return ['tls' => 'boolean', 'port' => 'integer', 'revision' => 'integer'];
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'database_profile_project', 'profile_id', 'project_id');
    }

    public function credential(): HasOne
    {
        return $this->hasOne(DatabaseProfileCredential::class, 'profile_id');
    }

    /** Não reutiliza a senha salva após mudar a conta, o servidor ou a proteção do transporte. */
    public function sameDestination(self $other): bool
    {
        $fields = ['engine', 'host', 'port', 'user', 'tls'];

        return $this->only($fields) === $other->only($fields);
    }
}
