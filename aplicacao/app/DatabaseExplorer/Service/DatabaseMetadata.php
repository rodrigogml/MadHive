<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Service;

use App\DatabaseExplorer\Entity\DatabaseProfile;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Metadados pessoais do perfil. O navegador escolhe objetos e posições. Somente o leitor do servidor
 * fornece o conteúdo de um retrato ou exportação. Nunca aceita linhas, SQL ou um modelo enviado pelo cliente.
 */
final class DatabaseMetadata
{
    private const ID = ['required', 'string', 'max:64', 'not_regex:/\x00/'];

    private const NAME = ['required', 'string', 'max:80', 'not_regex:/[\x00-\x1f\x7f]/'];

    public function __construct(
        private readonly DatabaseConnection $connections,
        private readonly DatabaseProfiles $profiles,
        private readonly DatabaseTarget $targets,
    ) {}

    /**
     * @throws HttpException Para retenção ou exportação não autorizada,
     *                       alteração concorrente do acesso, perda de visibilidade e limites do recorte.
     */
    public function handle(DatabaseProfile $profile, string $action, array $input, #[SensitiveParameter] string $password, Closure $verify): array
    {
        $this->targets->check($profile);
        abort_unless($profile->metadataPermissions()[$action === 'export' ? 'export' : 'store'],
            403, 'Operação sobre metadados não autorizada para este servidor.');

        $schema = validator($input, ['schema' => self::ID])->validate()['schema'];
        if ($action === 'favorite') {
            $item = validator($input, ['schema' => self::ID, 'object' => self::ID, 'type' => ['required', 'in:table,view']])->validate();
            $enabled = validator($input, ['enabled' => ['required', 'boolean:strict']])->validate()['enabled'];
            if ($enabled) {
                $seen = $this->capture($profile, $password, [['schema' => $schema, 'name' => $item['object']]]);
                abort_unless(($seen['items'][0]['type'] ?? null) === $item['type'], 404, 'Objeto indisponível.');
            }

            return DB::transaction(function () use ($profile, $item, $enabled, $verify) {
                $owner = $this->profiles->find($profile->id, $profile->revision, true);
                $verify();
                $list = array_values(array_filter($owner->favorites ?? [], static fn ($row) => $row !== $item));
                if ($enabled) {
                    abort_if(count($list) >= 50, 422, 'Limite de 50 favoritos por conexão.');
                    array_unshift($list, $item);
                }
                $owner->favorites = $list;
                $owner->save();

                return ['favorites' => $list];
            });
        }

        $views = DB::table('database_diagrams')->where('profile_id', $profile->id);
        if ($action === 'views') {
            $verify();

            return ['views' => $views->orderByDesc('created_at')->get(['id', 'schema_name', 'name', 'created_at'])
                ->filter(fn ($row) => $row->schema_name === $schema)->values()];
        }

        if (in_array($action, ['restore', 'forget'], true)) {
            $id = validator($input, ['id' => ['required', 'uuid']])->validate()['id'];
            $view = $views->where('id', $id)->first();
            abort_unless($view && $view->schema_name === $schema, 404, 'Vista não encontrada.');
            if ($action === 'forget') {
                $verify();
                $views->delete();

                return [];
            }
            $snapshot = Crypt::decrypt($view->observation);
            $current = $this->capture($profile, $password, $snapshot['selection']);
            $verify();
            // Um perfil que perdeu acesso a uma tabela não deve receber seus campos históricos.
            $allowed = [];
            foreach ($current['items'] as $table) {
                $allowed[$table['schema']][$table['name']] = true;
            }
            $snapshot['items'] = array_values(array_filter($snapshot['items'],
                fn ($table) => isset($allowed[$table['schema']][$table['name']])));

            return ['snapshot' => $snapshot, 'current' => $current, 'layout' => Crypt::decrypt($view->layout)];
        }

        $data = $this->selection($input, $action === 'snapshot');
        $source = $this->capture($profile, $password, $data['selection']);
        $verify();
        abort_unless(count($source['items']) === count($data['selection']), 422,
            'Alguns objetos deixaram de estar visíveis. Atualize o diagrama antes de continuar.');
        if ($action === 'export') {
            return $source;
        }

        $snapshot = $source + [
            'format' => 1, 'name' => $data['name'], 'scope' => $data['scope'], 'schema' => $schema,
            'selection' => $data['selection'], 'observedAt' => now()->toIso8601String(),
            'origin' => $profile->only(['id', 'revision', 'name', 'environment', 'engine', 'host', 'port']),
        ];

        return DB::transaction(function () use ($profile, $views, $verify, $schema, $snapshot, $data) {
            $this->profiles->find($profile->id, $profile->revision, true);
            $verify();
            abort_if((clone $views)->count() >= 30, 422, 'Limite de 30 vistas por conexão. Exclua uma anterior para continuar.');
            $id = (string) Str::uuid();
            $views->insert([
                'id' => $id, 'profile_id' => $profile->id, 'schema_name' => $schema, 'name' => $data['name'],
                'observation' => Crypt::encrypt($snapshot), 'layout' => Crypt::encrypt($data['layout']),
                'created_at' => now(),
            ]);

            return ['id' => $id, 'snapshot' => $snapshot];
        });
    }

    private function selection(array $input, bool $save): array
    {
        $list = ['required', 'list', 'max:1000'];
        validator($input, ['selection' => $list, 'layout.positions' => ['sometimes', 'list', 'max:1000']])->validate();
        $data = validator($input, [
            'selection' => $list,
            'selection.*' => ['array:schema,name'],
            'selection.*.schema' => self::ID, 'selection.*.name' => self::ID,
        ] + ($save ? [
            'name' => self::NAME, 'scope' => ['required', 'in:selection,schema,neighbors'],
            'layout' => ['present', 'array:positions,fields,zoom'],
            'layout.fields' => ['sometimes', 'required', 'in:all,keys,none'],
            'layout.zoom' => ['sometimes', 'numeric:strict', 'between:0.15,2'],
            'layout.positions' => ['sometimes', 'list', 'max:1000'],
            'layout.positions.*' => ['array:schema,name,x,y,pinned'],
            'layout.positions.*.schema' => self::ID, 'layout.positions.*.name' => self::ID,
            'layout.positions.*.x' => ['required', 'numeric:strict', 'between:-10000000,10000000'],
            'layout.positions.*.y' => ['required', 'numeric:strict', 'between:-10000000,10000000'],
            'layout.positions.*.pinned' => ['required', 'boolean:strict'],
        ] : []))->validate();

        $included = [];
        foreach ($data['selection'] as $item) {
            abort_if(isset($included[$item['schema']][$item['name']]), 422, 'Objeto repetido na seleção.');
            $included[$item['schema']][$item['name']] = true;
        }
        foreach ($data['layout']['positions'] ?? [] as $position) {
            abort_unless(isset($included[$position['schema']][$position['name']]), 422, 'Posição fora do diagrama.');
        }

        return $data;
    }

    /** Lotes por esquema evitam uma consulta por tabela. Não conclui que objetos ausentes foram excluídos. */
    private function capture(DatabaseProfile $profile, #[SensitiveParameter] string $password, array $selection): array
    {
        $groups = [];
        foreach ($selection as $table) {
            $groups[$table['schema']][] = $table['name'];
        }
        abort_if(count($groups) > 10, 422, 'Limite de 10 esquemas por vista.');
        $items = $warnings = [];
        $bytes = 0;
        foreach ($groups as $schema => $names) {
            foreach (array_chunk($names, 100) as $batch) {
                $page = $this->connections->read($profile, $password, 'diagram', ['schema' => (string) $schema, 'objects' => $batch]);
                $version = $page['version'];
                $bytes += strlen(json_encode($page, JSON_THROW_ON_ERROR));
                abort_if($bytes > 4194304, 413, 'Os metadados excedem 4 MiB. Reduza a seleção.');
                array_push($items, ...$page['items']);
                array_push($warnings, ...$page['warnings']);
            }
        }
        if (count($items) !== count($selection)) {
            $warnings[] = 'Há objetos ausentes ou sem visibilidade. A comparação é parcial.';
        }

        return ['items' => $items, 'version' => $version, 'warnings' => array_values(array_unique($warnings))];
    }
}
