<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Protocolo Git LFS básico por HTTPS. Cada lote contém apenas o objeto selecionado.
 * URLs assinadas e cabeçalhos de transferência não saem do servidor.
 */
final class GitLfsTransfer
{
    private const JSON = 'application/vnd.git-lfs+json';

    public function __construct(
        private readonly GitRemotes $remotes,
        private readonly GitTransport $transport,
        private readonly GitLfsObjects $objects,
    ) {}

    /** Não usa adaptadores, proxies ou URLs LFS definidos no conteúdo de uma revisão. */
    public function targets(GitReader $git, Project $project): array
    {
        $result = [];
        foreach ($this->remotes->execute($git, $project, 'list', [])['remotes'] as $remote) {
            foreach (['url', 'pushUrl'] as $field) {
                $url = $remote[$field];
                if (! $url || ! str_starts_with($url, 'https://')) {
                    continue;
                }
                $target = $url.(str_ends_with($url, '.git') ? '' : '.git').'/info/lfs';
                $result[$target] = ['url' => $target, 'remote' => $remote['name'], 'source' => $url];
            }
        }

        return array_values($result);
    }

    /** @throws GitReadException Se o destino mudar, o servidor recusar a operação ou o objeto não corresponder ao ponteiro. */
    public function execute(GitReader $git, Project $project, string $action, array $input, array $item): array
    {
        $git->guardTransport();
        $targets = array_column($this->targets($git, $project), null, 'url');
        $target = $input['target'] ?? null;
        if (! is_string($target) || ! isset($targets[$target])) {
            throw new GitReadException('Confira o remoto HTTPS e o destino LFS novamente.');
        }
        $authorization = $this->transport->httpsAuthorization($project, $targets[$target]['source']);
        $headers = $authorization ? ['Authorization' => $authorization] : [];
        if (in_array($action, ['remote-lfs-locks', 'remote-lfs-lock', 'remote-lfs-unlock'], true)) {
            return $this->locks($action, $item['path'], $target, $headers, $input['id'] ?? null);
        }
        $operation = $action === 'remote-lfs-fetch' ? 'download' : 'upload';
        $pointer = $item['pointer'];
        if (! $pointer || ! $pointer['size'] || $pointer['size'] > $this->objects->limit() || $item['corrupt']
            || ($operation === 'upload') !== $item['available']) {
            throw new GitReadException('O objeto não está disponível para transferência ou excede o limite do servidor.');
        }
        $payload = ['operation' => $operation, 'transfers' => ['basic'], 'objects' => [$pointer], 'hash_algo' => 'sha256'];
        $batch = $this->request('POST', $target.'/objects/batch', $headers, $payload);
        $object = $batch['objects'][0] ?? null;
        if (($batch['transfer'] ?? 'basic') !== 'basic' || isset($object['error'])
            || ($object['oid'] ?? null) !== $pointer['oid'] || ($object['size'] ?? null) !== $pointer['size']) {
            throw new GitReadException('O servidor Git LFS não disponibilizou o objeto esperado. O arquivo local foi mantido.');
        }
        $job = $object['actions'][$operation] ?? null;
        if ($operation === 'upload' && ! isset($object['actions'])) {
            return ['message' => 'O objeto já está disponível no servidor Git LFS.'];
        }
        $credentials = ($object['authenticated'] ?? false) ? [] : $headers;
        [$url, $auth] = $this->destination($target, $job, $credentials);
        if ($operation === 'download') {
            $this->objects->store($git, $pointer, fn ($output) => $this->request('GET', $url, $auth,
                output: $output, length: $pointer['size']));

            return ['message' => 'Objeto recebido e verificado. O arquivo no disco foi preservado.'];
        }

        $source = $this->objects->openVerified($git, $pointer);
        try {
            $this->request('PUT', $url, $auth, upload: $source);
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }
        if (isset($object['actions']['verify'])) {
            [$url, $auth] = $this->destination($target, $object['actions']['verify'], $credentials);
            $this->request('POST', $url, $auth, $pointer);
        }

        return ['message' => 'Objeto Git LFS enviado. Publique o commit com o ponteiro em Remotos.'];
    }

    private function locks(string $action, string $path, string $target, #[\SensitiveParameter] array $headers, mixed $id): array
    {
        $url = $target.'/locks';
        if ($action === 'remote-lfs-lock') {
            $result = $this->request('POST', $url, $headers, ['path' => $path]);
            if (($result['lock']['path'] ?? null) !== $path) {
                throw new GitReadException('O servidor não confirmou a trava no caminho selecionado. Consulte as travas novamente.');
            }

            return ['message' => 'Trava criada no servidor Git LFS.'];
        }
        $list = $this->request('GET', $url.'?path='.rawurlencode($path), $headers);
        if (! is_array($list['locks'] ?? null)) {
            throw new GitReadException('O servidor não retornou a lista de travas Git LFS.');
        }
        $locks = [];
        foreach ($list['locks'] as $lock) {
            $lockId = $lock['id'] ?? null;
            if (($lock['path'] ?? null) !== $path || ! is_string($lockId) || ! preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $lockId)) {
                continue;
            }
            if ($action === 'remote-lfs-unlock' && $lockId === $id) {
                $this->request('POST', $url.'/'.$lockId.'/unlock', $headers, ['force' => false]);

                return ['message' => 'Trava liberada no servidor Git LFS.'];
            }
            $name = $lock['owner']['name'] ?? null;
            $locks[] = ['id' => $lockId, 'owner' => is_string($name) ? mb_substr($name, 0, 120) : 'Responsável não informado'];
        }
        if ($action === 'remote-lfs-unlock') {
            throw new GitReadException('A trava mudou. Consulte novamente antes de liberar.');
        }

        return compact('locks');
    }

    /** Cada URL de ação precisa passar pela lista de hosts. A credencial do perfil só vale na mesma origem. */
    private function destination(string $target, #[\SensitiveParameter] mixed $job, #[\SensitiveParameter] array $headers): array
    {
        $url = $job['href'] ?? null;
        $given = $job['header'] ?? [];
        if (! is_string($url) || strlen($url) > 16384 || preg_match('~[\\\\#\x00-\x20\x7f]~', $url)
            || ! preg_match('~\Ahttps://([a-zA-Z0-9.-]+(?::[1-9]\d{0,4})?)/.+\z~', $url, $parts)
            || ! in_array(strtolower($parts[1]), array_map('strtolower', config('madhive.git.hosts', [])), true)
            || ! is_array($given)) {
            throw new GitReadException('Destino de transferência fora dos servidores autorizados ou resposta LFS incompatível.');
        }
        $out = str_starts_with($target, 'https://'.strtolower($parts[1]).'/') ? $headers : [];
        foreach ($given as $name => $value) {
            if (! is_string($name) || ! is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)
                || ! preg_match('/\A(?:authorization|content-type|x-[a-z0-9-]+)\z/i', $name)) {
                throw new GitReadException('O servidor solicitou um cabeçalho de transferência incompatível.');
            }
            $out[match (strtolower($name)) {
                'authorization' => 'Authorization',
                'content-type' => 'Content-Type',
                default => $name,
            }] = $value;
        }

        return [$url, $out];
    }

    private function request(string $method, #[\SensitiveParameter] string $url, #[\SensitiveParameter] array $headers,
        ?array $json = null, $upload = null, $output = null, int $length = 0): array
    {
        try {
            // O transporte HTTP por streams do PHP materializa a requisição inteira em memória.
            // O cURL lê o recurso de upload em blocos quando o modo stream da resposta está desligado.
            if ($upload && ! extension_loaded('curl') && fstat($upload)['size'] > 1048576) {
                throw new GitReadException('Ative a extensão cURL no servidor para enviar objetos maiores que 1 MiB.');
            }
            $http = Http::withoutRedirecting()->connectTimeout(10)->timeout(90)
                ->withOptions(['stream' => ! $upload, 'proxy' => '', 'verify' => true, 'decode_content' => false])
                ->withHeaders($headers)->accept($output || $upload ? 'application/octet-stream' : self::JSON);
            if ($upload) {
                $http->withBody($upload, $headers['Content-Type'] ?? 'application/octet-stream');
            } elseif ($json !== null) {
                $http->withBody(json_encode($json, JSON_THROW_ON_ERROR), self::JSON);
            }
            $response = $http->send($method, $url);
            if (! $response->successful()) {
                throw new GitReadException(match ($response->status()) {
                    401, 403 => 'Operação Git LFS recusada. Confira o perfil da conta e as permissões.',
                    409, 423 => 'O arquivo já está travado. Consulte o responsável antes de continuar.',
                    404, 410 => 'Objeto ou serviço Git LFS indisponível no servidor.',
                    default => 'O servidor Git LFS não concluiu a operação. Confira o estado antes de repetir.',
                });
            }
            if ($upload) {
                return [];
            }
            $body = $response->toPsrResponse()->getBody();
            $bytes = '';
            $remaining = $output ? $length : 1048576;
            while (! $body->eof()) {
                $chunk = $body->read(65536);
                $remaining -= strlen($chunk);
                if ($remaining < 0 || ($chunk === '' && ! $body->eof())) {
                    throw new GitReadException('A resposta Git LFS excedeu o tamanho esperado ou foi interrompida.');
                }
                if ($output) {
                    if (fwrite($output, $chunk) !== strlen($chunk)) {
                        throw new GitReadException('Falha ao gravar o objeto Git LFS.');
                    }
                } else {
                    $bytes .= $chunk;
                }
            }
            $result = $bytes === '' ? [] : json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($result)) {
                throw new GitReadException('Resposta Git LFS inválida.');
            }

            return $result;
        } catch (GitReadException $error) {
            throw $error;
        } catch (Throwable) {
            throw new GitReadException('Não foi possível contatar o serviço Git LFS ou interpretar a resposta.');
        } finally {
            if (isset($response)) {
                $response->close();
            }
        }
    }
}
