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

    protected $hidden = ['credential', 'user_id', 'favorites'];

    protected function casts(): array
    {
        return ['favorites' => 'encrypted:array', 'tls' => 'boolean', 'port' => 'integer', 'revision' => 'integer'];
    }

    /** O administrador pode autorizar leitura, retenção e exportação em conjuntos diferentes de servidores. */
    public function metadataPermissions(): array
    {
        $target = $this->host.':'.$this->port;

        return [
            'store' => in_array($target, config('database_explorer.store'), true),
            'export' => in_array($target, config('database_explorer.export'), true),
        ];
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
        return $this->tls === $other->tls && $this->sameCatalog($other);
    }

    public function sameCatalog(self $other): bool
    {
        $fields = ['engine', 'host', 'port', 'user'];

        return $this->only($fields) === $other->only($fields);
    }
}
