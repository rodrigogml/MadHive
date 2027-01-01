<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectFilePreview;
use App\Project\Service\ProjectFileWriter;
use App\Project\Service\ProjectTextEditor;
use App\Project\Service\ProjectTextPreview;

/** Inicialização e manutenção do conjunto de arquivos rastreados. Nenhuma ação faz limpeza recursiva. */
final class GitLocalFiles
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly ProjectDirectory $directories,
        private readonly ProjectFilePreview $preview,
        private readonly ProjectTextEditor $editor,
        private readonly ProjectTextPreview $texts,
    ) {}

    /** Inicializa somente uma pasta existente, sem reaproveitar metadados ou modelos do servidor. */
    public function initialize(Project $project, string $root, array $input): array
    {
        $data = validator($input, [
            'branch' => ['required', 'string', 'max:200', 'not_regex:/[\x00-\x20]/'],
            'confirmed' => ['required', 'accepted'],
        ])->validate();
        $this->repositories->validatePath($root);
        $path = $this->directories->projectFolder($project->path, $root);
        if ($this->directories->validate($path) !== $path || is_link($path) || @lstat($path.'/.git') !== false
            || is_file($path.'/HEAD') && is_dir($path.'/objects')) {
            throw new GitReadException('Escolha uma pasta do projeto que ainda não tenha repositório Git.');
        }
        $git = new GitReader($path, $path.DIRECTORY_SEPARATOR.'.git', false);
        $branch = $data['branch'];
        if (str_starts_with($branch, '-') || $branch === 'HEAD'
            || $git->read(['check-ref-format', 'refs/heads/'.$branch], optional: true) === null) {
            throw new GitReadException('Nome de branch inicial inválido.');
        }
        $git->write(['init', '--quiet', '--template=', '--initial-branch='.$branch, '--', '.']);

        return ['message' => 'Repositório criado. A branch inicial é '.$branch.'.'];
    }

    /** @throws GitReadException Quando o alvo ou as regras diferem da prévia ou o arquivo não pode ser removido com segurança. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current): array
    {
        if ($action === 'ignore' || $action === 'ignore-preview') {
            return $this->ignore($git, $action, $input, $project);
        }
        $data = validator($input, [
            'path' => ['required', 'string', 'max:4096'],
            'confirmed' => ['required', 'accepted'],
        ])->validate();
        $path = $data['path'];
        $this->repositories->validatePath($path);
        $file = $this->directories->projectFolder($git->directory, $path);
        if (! $this->preview->reader(basename($file), asText: false, asHex: true)[0] || ! is_file($file) || is_link($file)
            || $this->directories->validate(dirname($file)) !== dirname($file) || realpath($file) !== $file) {
            throw new GitReadException('Selecione um arquivo regular e acessível na pasta do projeto.');
        }
        if ($action === 'untrack') {
            $git->write(['rm', '--cached', '--', $path]);

            return ['message' => 'Remoção do controle de versão preparada. O arquivo permanece no disco.'];
        }
        $change = array_column($current['changes'], null, 'path')[$path] ?? null;
        if (($change['x'] ?? null) !== '?' || ! ProjectFileWriter::canReplace($file)
            || $git->read(['ls-files', '-z', '--others', '--exclude-standard', '--', $path]) !== $path."\0"
            || ! @unlink($file)) {
            throw new GitReadException('A limpeza exige um arquivo não rastreado, sem links, que possa ser removido.');
        }

        return ['message' => 'Arquivo não rastreado removido do disco.'];
    }

    private function ignore(GitReader $git, string $action, array $input, Project $project): array
    {
        $data = validator($input, [
            'rules' => ['required', 'string', 'max:16384', 'not_regex:/\x00/'],
            'original' => ['sometimes', 'nullable', 'string'],
            'confirmed' => ['sometimes', 'accepted'],
        ])->validate();
        $name = '.gitignore';
        $file = $git->directory.DIRECTORY_SEPARATOR.$name;
        $original = null;
        if (is_link($file) || file_exists($file)) {
            if (! ProjectFileWriter::canReplace($file) || filesize($file) > 512 * 1024) {
                throw new GitReadException('O .gitignore está protegido ou excede 512 KiB.');
            }
            $original = @file_get_contents($file);
            if ($original === false || ! mb_check_encoding($original, 'UTF-8') || str_contains($original, "\0")) {
                throw new GitReadException('Não foi possível ler o .gitignore como texto UTF-8.');
            }
        }
        $old = $original ?? '';
        $eol = str_contains($old, "\r\n") ? "\r\n" : "\n";
        $rules = preg_split('/\r\n?|\n/', $data['rules']);
        $extra = array_diff(array_unique($rules), preg_split('/\r\n?|\n/', $old), ['']);
        if (! $extra) {
            throw new GitReadException('Nenhuma regra nova para acrescentar ao .gitignore.');
        }
        $text = $old.($old !== '' && ! str_ends_with($old, "\n") ? $eol : '').implode($eol, $extra).$eol;
        if ($action === 'ignore-preview') {
            return compact('original', 'text');
        }
        if (($data['confirmed'] ?? false) !== true || ! array_key_exists('original', $data) || $original !== $data['original']) {
            throw new GitReadException('Revise as regras novamente antes de gravar o .gitignore.');
        }
        // O salvamento do MadEditor já preserva a marca do arquivo original.
        $result = $original === null
            ? $this->editor->create($project, $input['root'], $name, $text, true)
            : $this->editor->save($project, $input['root'], $name,
                str_starts_with($original, "\u{FEFF}") ? substr($text, 3) : $text,
                $this->texts->editVersion($project, $file, $original), true);
        if (! $result->isSuccessful()) {
            throw new GitReadException('Não foi possível salvar o .gitignore. Confira o arquivo no MadEditor.');
        }

        return ['message' => 'Regras salvas no .gitignore. Arquivos já rastreados continuam no índice.'];
    }
}
