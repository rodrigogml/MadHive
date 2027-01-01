<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectFilePreview;

/** Compõe o commit exclusivamente com o índice revisado. Nenhuma ação prepara arquivos, busca ou publica referências. */
final class GitCommit
{
    private const DIFF = ['diff', '--cached', '--ita-invisible-in-index', '--no-ext-diff', '--no-textconv', '--no-color', '--ignore-submodules=dirty'];

    public function __construct(private readonly ProjectFilePreview $preview) {}

    /** @throws GitReadException Quando o índice não corresponde à prévia ou o repositório não aceita a operação. */
    public function execute(GitReader $git, string $action, array $input): array
    {
        if ($git->bare) {
            throw new GitReadException('O commit requer uma cópia de trabalho.');
        }

        return match ($action) {
            'identity' => $this->identity($git, $input),
            'commit-preview' => $this->inspect($git, validator($input, ['amend' => ['sometimes', 'boolean:strict']])->validate()['amend'] ?? false),
            'commit' => $this->commit($git, $input),
        };
    }

    private function identityRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200', 'not_regex:/[\p{Cc}<>]/u'],
            'email' => ['required', 'string', 'max:254', 'regex:/\A[^\p{Cc}\s<>@]+@[^\p{Cc}\s<>@]+\z/u'],
        ];
    }

    private function identity(GitReader $git, array $input): array
    {
        $identity = validator($input, $this->identityRules(), [
            'name.*' => 'Informe o nome da pessoa responsável sem quebras de linha, < ou >.',
            'email.*' => 'Informe o e-mail da pessoa responsável pelo commit.',
        ])->validate();

        foreach ($identity as $key => $value) {
            $git->write(['config', '--local', '--replace-all', 'user.'.$key, trim($value)]);
        }

        return ['message' => 'Identidade salva neste repositório.'];
    }

    /** A lista de uma correção mostra a diferença final contra o primeiro pai, inclusive em um commit inicial. */
    private function inspect(GitReader $git, bool $amend): array
    {
        $head = trim($git->read(['rev-parse', '--verify', 'HEAD'], optional: true) ?? '');
        if ($amend && $head === '') {
            throw new GitReadException('Não há um commit anterior para corrigir.');
        }
        $branch = trim($git->read(['symbolic-ref', '-q', 'HEAD'], optional: true) ?? '');
        $base = $head;
        if ($amend) {
            $base = trim($git->read(['rev-parse', '--verify', 'HEAD^1'], optional: true) ?? '');
        }
        $args = self::DIFF;
        if ($head !== '') {
            $args[] = $base ?: trim($git->read(['hash-object', '-t', 'tree', '--stdin']));
        }
        $raw = $git->read([...$args, '--raw', '-z', '--no-abbrev', '-M', '--']);
        $records = explode("\0", $raw);
        $files = [];
        $warnings = [];
        $sensitive = false;
        for ($i = 0; isset($records[$i + 1]);) {
            $status = explode(' ', $records[$i++])[4][0];
            if ($status === 'U') {
                throw new GitReadException('Resolva os conflitos antes de criar o commit.');
            }
            if (count($files) >= 3000) {
                throw new GitReadException('Há mais de 3.000 alterações. Divida a preparação para revisar o commit inteiro.');
            }
            $oldPath = in_array($status, ['R', 'C'], true) ? $records[$i++] : null;
            $path = $records[$i++];
            $files[] = compact('path', 'oldPath', 'status');
            if ($status !== 'D' && $this->preview->reader(basename($path), asText: false, asHex: true)[0] === null) {
                $sensitive = true;
            }
        }
        if ($sensitive) {
            $warnings[] = 'Há arquivos com nomes sensíveis na preparação. Confira se devem ser versionados.';
        }
        if ($files) {
            $this->checkLines($git, $args, $warnings);
        }
        $published = $amend && trim($git->read(['for-each-ref', '--format=%(refname)', '--count=1',
            '--contains='.$head, 'refs/remotes'])) !== '';
        if ($published) {
            $warnings[] = 'Uma referência remota conhecida já contém este commit. Corrigir reescreve o histórico local.';
        }
        if ($branch === '') {
            $warnings[] = 'HEAD está destacado. O novo commit não ficará em uma branch local.';
        }
        $config = [];
        $local = $git->read(['config', '--local', '--no-includes', '-z', '--get-regexp',
            '^(user\.(email|name|signingkey)|gpg\.format|commit\.gpgsign|core\.hookspath)$'], optional: true);
        foreach (explode("\0", $local ?? '') as $record) {
            if (str_contains($record, "\n")) {
                [$key, $value] = explode("\n", $record, 2);
                $config[$key] = $value;
            }
        }
        $name = $config['user.name'] ?? '';
        $email = $config['user.email'] ?? '';
        $signing = ($config['gpg.format'] ?? 'openpgp') === 'openpgp' && ! empty($config['user.signingkey']);
        $signByDefault = in_array(strtolower($config['commit.gpgsign'] ?? 'false'), ['true', '1', 'on', 'yes'], true);
        $hooks = [];
        if (isset($config['core.hookspath'])) {
            $hooks[] = 'Pasta personalizada de hooks';
        } else {
            foreach (['pre-commit', 'prepare-commit-msg', 'commit-msg', 'post-commit', 'reference-transaction', 'post-index-change', 'post-rewrite'] as $nameOfHook) {
                if (is_file(($git->common ?? $git->metadata).'/hooks/'.$nameOfHook)) {
                    $hooks[] = $nameOfHook;
                }
            }
        }
        $hooksAllowed = (bool) config('madhive.git.hooks');
        $recent = [];
        $lastAuthor = '';
        if ($head !== '') {
            $entries = explode("\0", $git->read(['log', '-z', '--no-show-signature', '--no-notes', '-8',
                '--format=%an <%ae>%x00%B', $head, '--']));
            $lastAuthor = $entries[0];
            for ($i = 1; isset($entries[$i]); $i += 2) {
                $recent[] = rtrim($entries[$i]);
            }
        }
        // O token detecta até mudanças no conteúdo de um arquivo que continuou marcado como preparado.
        $review = hash('sha256', serialize([$branch, $head, $raw, $amend, $warnings, $config, $hooks, $hooksAllowed]));

        return compact('review', 'base', 'files', 'warnings', 'published', 'name', 'email', 'recent', 'lastAuthor',
            'signing', 'signByDefault', 'hooks', 'hooksAllowed');
    }

    /** Os alertas não levam para o cliente linhas privadas dos arquivos preparados. */
    private function checkLines(GitReader $git, array $args, array &$warnings): void
    {
        try {
            $patch = $git->read([...$args, '--no-renames', '--unified=0', '--']);
        } catch (GitReadException) {
            $warnings[] = 'A verificação do texto ficou incompleta. Revise manualmente os arquivos preparados.';

            return;
        }
        $checks = [
            'Espaços ou tabulações no fim de linhas adicionadas.' => '/[ \t]\r?\z/',
            'Há marcações TODO ou FIXME em linhas adicionadas.' => '/\b(?:TODO|FIXME)\b/i',
            'Possível segredo em linha adicionada. Revise as credenciais antes de continuar.' => '~-----BEGIN (?:[\w ]+ )?PRIVATE KEY-----|(?:gh[pousr]_|glpat-|github_pat_)[\w-]{16,}|(?:password|senha|token|api[_-]?key|secret)[\'"]?\s*[:=]\s*[\'"]?[^\s\'"]{8,}~i',
        ];
        // Evita alocar uma lista adicional de todas as linhas de um patch grande.
        for ($line = strtok($patch, "\n"); $line !== false && $checks; $line = strtok("\n")) {
            if (! str_starts_with($line, '+') || str_starts_with($line, '+++ ')) {
                continue;
            }
            foreach ($checks as $message => $regex) {
                if (preg_match($regex, $line)) {
                    $warnings[] = $message;
                    unset($checks[$message]);
                }
            }
        }
    }

    private function commit(GitReader $git, array $input): array
    {
        $data = validator($input, [
            ...$this->identityRules(),
            'message' => ['required', 'string', 'max:65536', 'not_regex:/\x00/'],
            'review' => ['required', 'string', 'size:64'],
            'author' => ['nullable', 'string', 'max:460'],
            'coauthors' => ['sometimes', 'array', 'max:30'],
            'coauthors.*' => ['string', 'max:460'],
            'amend' => ['sometimes', 'boolean:strict'],
            'sign' => ['sometimes', 'boolean:strict'],
            'signOff' => ['sometimes', 'boolean:strict'],
            'hooks' => ['sometimes', 'boolean:strict'],
            'acknowledge' => ['sometimes', 'boolean:strict'],
        ], [
            'name.*' => 'Informe o nome da pessoa responsável pelo commit.',
            'email.*' => 'Informe um e-mail válido para o commit.',
            'message.*' => 'Informe uma mensagem de commit válida.',
            'review.*' => 'Revise o índice antes de confirmar o commit.',
        ])->validate();
        $amend = $data['amend'] ?? false;
        $state = $this->inspect($git, $amend);
        if (! hash_equals($state['review'], $data['review'])) {
            throw new GitReadException('A preparação ou o histórico mudou. Revise o commit novamente.');
        }
        if (! $amend && ! $state['files']) {
            throw new GitReadException('Prepare pelo menos uma alteração antes de criar o commit.');
        }
        $sign = $data['sign'] ?? false;
        $hooks = $data['hooks'] ?? false;
        if ($sign && ! $state['signing']) {
            throw new GitReadException('Configure uma chave OpenPGP neste repositório antes de assinar.');
        }
        if ($hooks && ! $state['hooksAllowed']) {
            throw new GitReadException('A execução de hooks não foi autorizada pelo servidor.');
        }
        if (! ($data['acknowledge'] ?? false) && ($state['warnings'] || (! $hooks && $state['hooks']) || (! $sign && $state['signByDefault']))) {
            throw new GitReadException('Confira e confirme os avisos da revisão.');
        }
        $args = ['commit', '--file=-', '--cleanup=whitespace', $sign ? '--gpg-sign' : '--no-gpg-sign'];
        if ($amend) {
            $args[] = '--amend';
        }
        if ($data['signOff'] ?? false) {
            $args[] = '--signoff';
        }
        $author = trim($data['author'] ?? '');
        if ($author !== '') {
            $args[] = '--author='.$this->person($author);
        }
        $message = trim($data['message']);
        if (! ($data['acknowledge'] ?? false) && mb_strlen(explode("\n", $message, 2)[0]) > 72) {
            throw new GitReadException('A primeira linha excede 72 caracteres. Revise o assunto antes de continuar.');
        }
        $coauthors = array_map($this->person(...), $data['coauthors'] ?? []);
        if ($coauthors) {
            $message .= "\n\nCo-authored-by: ".implode("\nCo-authored-by: ", array_unique($coauthors));
        }
        $name = trim($data['name']);
        $email = trim($data['email']);
        $git->write($args, $message."\n", [
            'GIT_COMMITTER_NAME' => $name, 'GIT_COMMITTER_EMAIL' => $email,
            'GIT_AUTHOR_NAME' => $name, 'GIT_AUTHOR_EMAIL' => $email,
        ], $hooks);
        $hash = trim($git->read(['rev-parse', '--verify', 'HEAD']));

        return [
            'hash' => $hash,
            'message' => ($amend ? 'Commit corrigido' : 'Commit criado').' localmente · '.substr($hash, 0, 8)
                .($hooks ? '. Commit concluído com hooks autorizados.' : ''),
        ];
    }

    private function person(string $value): string
    {
        $value = trim($value);
        if (! preg_match('/\A[^\p{Cc}<>]+ <[^\p{Cc}\s<>@]+@[^\p{Cc}\s<>@]+>\z/u', $value)) {
            throw new GitReadException('Informe cada autoria no formato Nome <email@exemplo.com>.');
        }

        return $value;
    }
}
