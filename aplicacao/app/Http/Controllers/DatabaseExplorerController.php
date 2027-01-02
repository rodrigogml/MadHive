<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DatabaseExplorer\Entity\DatabaseProfile;
use App\DatabaseExplorer\Service\DatabaseConnection;
use App\DatabaseExplorer\Service\DatabaseMetadata;
use App\DatabaseExplorer\Service\DatabaseProfiles;
use App\DatabaseExplorer\Service\DatabaseSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Cadastro pessoal e operações de leitura do explorador. A API não recebe SQL, DSN ou opções livres de driver. */
final class DatabaseExplorerController
{
    private const REVISION = ['required', 'integer:strict', 'min:1'];

    private const PASSWORD = ['nullable', 'string', 'max:1024', 'not_regex:/\x00/'];

    public function __construct(
        private readonly DatabaseProfiles $profiles,
        private readonly DatabaseSessions $sessions,
        private readonly DatabaseConnection $connections
    ) {}

    public function index(): JsonResponse
    {
        return response()->json(['profiles' => $this->profiles->listing()]);
    }

    public function save(Request $request, ?string $profile = null): JsonResponse
    {
        $input = $this->form($request, $profile === null ? [] : ['revision' => self::REVISION]);

        return response()->json(['profile' => $this->profiles->save($profile, $input)], $profile === null ? 201 : 200);
    }

    public function destroy(Request $request, string $profile): Response
    {
        $this->profiles->delete($profile, $this->context($request)['revision']);

        return response()->noContent();
    }

    public function link(Request $request, string $profile, string $action): JsonResponse
    {
        $input = $this->context($request, true);

        return response()->json(['profile' => $this->profiles->link($profile, $input['revision'], $input['projectId'], $action === 'link')]);
    }

    /** Testa o rascunho sem alterar a conexão que atende às abas abertas. */
    public function test(Request $request): JsonResponse
    {
        $input = $this->form($request, [
            'id' => ['nullable', 'uuid'],
            'revision' => ['required_with:id', 'nullable', 'integer:strict', 'min:1'],
        ]);
        $draft = new DatabaseProfile($input);
        $original = isset($input['id']) ? $this->profiles->find($input['id'], $input['revision']) : null;
        $password = $this->profiles->password($draft, $input['password'] ?? null, $input['savePassword'] ? $original : null);

        return response()->json(['version' => $this->connections->probe($draft, $password)]);
    }

    public function connect(Request $request, string $profile): JsonResponse
    {
        $input = $this->context($request);
        $target = $this->profiles->authorized($profile, $input['revision'], $input['projectId'] ?? null);
        $password = $this->profiles->password($target, $input['password'] ?? null, $target);
        $version = $this->connections->probe($target, $password);
        $this->profiles->authorized($profile, $input['revision'], $input['projectId'] ?? null);
        $this->sessions->update($target, $password);

        return response()->json(['version' => $version]);
    }

    public function disconnect(Request $request, string $profile): Response
    {
        $input = $this->context($request);
        $this->sessions->update($this->profiles->find($profile, $input['revision']), null);

        return response()->noContent();
    }

    public function read(Request $request, string $profile, string $action): JsonResponse
    {
        $context = $this->context($request);
        $target = $this->profiles->authorized($profile, $context['revision'], $context['projectId'] ?? null);
        $input = $request->except(['password', 'revision', 'projectId']);
        $input['_profile'] = $profile.'/'.$target->revision.'/'.($context['projectId'] ?? '');
        $ticket = $this->sessions->ticket($target);
        $result = $this->connections->read($target, $this->sessions->password($ticket), $action, $input);

        // Descarta o resultado de uma leitura lenta se o perfil ou o vínculo foi revogado.
        $this->profiles->authorized($profile, $context['revision'], $context['projectId'] ?? null);
        abort_unless($ticket === $this->sessions->ticket($target), 409, 'A conexão mudou durante a consulta.');

        return response()->json($result, options: JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** A permissão de explorar uma conexão não implica poder guardar ou exportar seu catálogo. */
    public function metadata(Request $request, string $profile, string $operation, DatabaseMetadata $metadata): JsonResponse
    {
        $context = $this->context($request);
        $target = $this->profiles->authorized($profile, $context['revision'], $context['projectId'] ?? null);
        $ticket = $this->sessions->ticket($target);
        $result = $metadata->handle($target, $operation, $request->json()->all(), $this->sessions->password($ticket),
            function () use ($profile, $context, $target, $ticket) {
                $this->profiles->authorized($profile, $context['revision'], $context['projectId'] ?? null);
                abort_unless($ticket === $this->sessions->ticket($target), 409, 'A conexão mudou durante a consulta.');
            });

        return response()->json($result, options: JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function context(Request $request, bool $projectRequired = false): array
    {
        return validator($request->json()->all(), [
            'revision' => self::REVISION,
            'projectId' => [$projectRequired ? 'required' : 'nullable', 'string', 'max:36'],
            'password' => self::PASSWORD,
            'sql' => ['missing'],
        ], [
            'revision.*' => 'Atualize a lista de conexões para obter a revisão vigente.',
            'projectId.*' => 'Escolha o projeto para esta conexão.',
            'password.*' => 'Confira a senha informada.',
            'sql.*' => 'Somente consultas predefinidas estão disponíveis.',
        ])->validate();
    }

    private function form(Request $request, array $context): array
    {
        $safe = 'not_regex:/[\x00-\x1f\x7f]/';
        $input = validator($request->json()->all(), $context + [
            'name' => ['required', 'string', 'max:120', $safe],
            'environment' => ['required', 'in:development,test,staging,production,other'],
            'engine' => ['required', 'in:mysql'],
            'host' => ['required', 'string', 'max:255', $safe],
            'port' => ['required', 'integer:strict', 'between:1,65535'],
            'database' => ['nullable', 'string', 'max:64', $safe],
            'user' => ['required', 'string', 'max:128', $safe],
            'tls' => ['required', 'boolean:strict'],
            'password' => self::PASSWORD,
            'savePassword' => ['required', 'boolean:strict'],
            'resetMetadata' => ['sometimes', 'boolean:strict'],
            'sql' => ['missing'],
        ], [
            'name.*' => 'Informe um nome para a conexão com até 120 caracteres.',
            'environment.*' => 'Escolha o ambiente do servidor.',
            'engine.*' => 'Selecione MySQL para esta conexão.',
            'host.*' => 'Informe o endereço IPv4 ou localhost.',
            'port.*' => 'Informe uma porta entre 1 e 65535.',
            'database.*' => 'O banco inicial pode ter até 64 caracteres.',
            'user.*' => 'Informe o usuário do MySQL.',
            'password.*' => 'Confira a senha informada.',
            'savePassword.*' => 'Informe se deseja guardar a senha.',
            'tls.*' => 'Escolha a opção de transporte TLS.',
            'sql.*' => 'Somente consultas predefinidas estão disponíveis.',
        ])->validate();
        $input['name'] = trim($input['name']);
        $input['host'] = trim($input['host']);
        if (strtolower($input['host']) === 'localhost') {
            $input['host'] = '127.0.0.1';
        }
        $input['database'] ??= null;

        return $input;
    }
}
