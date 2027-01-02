<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Service;

use App\DatabaseExplorer\Entity\DatabaseProfile;
use App\Project\Entity\Project;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Resolve a identidade da conta em cada operação. Uma edição invalida todas as sessões da revisão anterior. */
final class DatabaseProfiles
{
    public function __construct(private readonly DatabaseTarget $targets, private readonly DatabaseSessions $sessions) {}

    public function listing(): array
    {
        $active = $this->sessions->revisions();

        return $this->owned()->with('projects:id')->withExists('credential')
            ->orderBy('name')->orderBy('id')->get()
            ->map(fn ($profile) => $this->describe($profile, ($active[$profile->id] ?? null) === $profile->revision))
            ->all();
    }

    private function owned(): Builder
    {
        return DatabaseProfile::query()->where('user_id', auth()->id());
    }

    /** @throws HttpException 404 para perfil alheio, 409 para cadastro desatualizado. */
    public function find(string $id, int $revision, bool $lock = false): DatabaseProfile
    {
        $profile = $this->owned()->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        abort_unless($profile && $profile->id === $id, 404, 'Conexão não encontrada.');
        abort_unless($profile->revision === $revision, 409, 'O cadastro mudou. Atualize a lista de conexões.');

        return $profile;
    }

    private function describe(DatabaseProfile $profile, ?bool $connected = null): array
    {
        $connected ??= $this->sessions->ticket($profile) !== null;
        $metadata = $profile->metadataPermissions();

        return $profile->only(['id', 'revision', 'name', 'environment', 'engine', 'host', 'port', 'user', 'database', 'tls']) + [
            'projectIds' => $profile->projects->pluck('id')->all(),
            'hasPassword' => (bool) $profile->credential_exists,
            'connected' => $connected,
            'metadata' => $metadata,
            'favorites' => $connected && $metadata['store'] ? ($profile->favorites ?? []) : [],
        ];
    }

    /** Uma tentativa em outro destino nunca recebe a senha cadastrada nem a da sessão. */
    public function password(DatabaseProfile $draft, #[SensitiveParameter] ?string $password, ?DatabaseProfile $original): string
    {
        if ($password !== null && $password !== '') {
            return $password;
        }
        if ($original && $original->sameDestination($draft)) {
            try {
                return $original->credential?->secret ?? '';
            } catch (DecryptException) {
                throw ValidationException::withMessages(['password' => 'Informe novamente a senha desta conexão.']);
            }
        }

        return '';
    }

    /** A credencial e o incremento de revisão fazem parte da mesma transação de cadastro. */
    public function save(?string $id, #[SensitiveParameter] array $input): array
    {
        $draft = new DatabaseProfile($input);
        $this->targets->check($draft);

        return DB::transaction(function () use ($draft, $id, $input) {
            $existing = $id === null ? null : $this->find($id, $input['revision'], true);
            $secret = $input['savePassword'] ? $this->password($draft, $input['password'] ?? null, $existing) : null;
            if ($secret === '') {
                throw ValidationException::withMessages(['password' => 'Informe a senha para guardá-la neste destino.']);
            }
            if ($existing) {
                $this->sessions->update($existing, null);
                if (! $existing->sameCatalog($draft)) {
                    $views = DB::table('database_diagrams')->where('profile_id', $id);
                    if (empty($input['resetMetadata']) && ($existing->favorites || $views->exists())) {
                        throw ValidationException::withMessages(['resetMetadata' => 'Confirme a exclusão das vistas e favoritos ou duplique a conexão para preservá-los.']);
                    }
                    $existing->favorites = null;
                    $views->delete();
                }
                $existing->fill($input);
                $existing->revision++;
            }
            $profile = $existing ?? $draft;
            $profile->user_id = auth()->id();
            $profile->save();
            if ($secret === null) {
                $profile->credential()->delete();
            } else {
                $profile->credential()->updateOrCreate([], ['secret' => $secret]);
            }

            return $this->describe($profile->load('projects:id')->loadExists('credential'));
        });
    }

    public function delete(string $id, int $revision): void
    {
        DB::transaction(function () use ($id, $revision) {
            $profile = $this->find($id, $revision, true);
            $this->sessions->update($profile, null);
            $profile->delete();
        });
    }

    /** Vincular só organiza os perfis da própria conta no projeto. */
    public function link(string $id, int $revision, string $project, bool $attach): array
    {
        return DB::transaction(function () use ($id, $revision, $project, $attach) {
            $profile = $this->find($id, $revision, true);
            abort_unless(Project::query()->whereKey($project)->value('id') === $project, 404, 'Projeto não encontrado.');
            if ($attach) {
                $profile->projects()->syncWithoutDetaching([$project]);
            } else {
                $profile->projects()->detach($project);
            }

            return $this->describe($profile->load('projects:id')->loadExists('credential'));
        });
    }

    public function authorized(string $id, int $revision, ?string $project): DatabaseProfile
    {
        $profile = $this->find($id, $revision);
        if ($project !== null) {
            abort_unless($profile->projects()->whereKey($project)->value('projects.id') === $project,
                403, 'Esta conexão não está vinculada ao projeto.');
        }

        return $profile;
    }
}
