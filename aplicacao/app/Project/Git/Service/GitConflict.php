<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectFilePreview;
use App\Project\Service\ProjectFileWriter;
use App\Project\Service\ProjectTextEditor;
use App\Project\Service\ProjectTextPreview;

/**
 * Apresenta os três estágios do índice e a cópia de trabalho. Nunca presume a presença dos dois lados.
 * Em renomeações para destinos diferentes, o Git representa cada nome como uma entrada independente.
 */
final class GitConflict
{
    private const REGULAR = ['100644', '100755'];

    public function __construct(
        private readonly GitLocalRefs $refs,
        private readonly GitComparison $comparison,
        private readonly ProjectFilePreview $preview,
        private readonly ProjectTextEditor $editor,
        private readonly ProjectTextPreview $texts,
    ) {}

    /** @throws GitReadException Quando a revisão expirou, o arquivo está protegido ou o resultado ainda contém conflitos. */
    public function execute(GitReader $git, string $action, array $input, Project $project, array $state): array
    {
        $data = validator($input, ['path' => ['required', 'string', 'max:4096', 'not_regex:/\x00/']] + ($action === 'conflict-resolve' ? [
            'review' => ['required', 'string', 'size:64'],
            'choice' => ['required', 'in:ours,theirs,delete,disk,text'],
            'mode' => ['sometimes', 'string', 'in:100644,100755'],
            'text' => ($input['choice'] ?? null) === 'text' ? ['present', 'string'] : ['exclude'],
        ] : []))->validate();
        $path = $data['path'];
        $this->refs->guardPaths($git, $path);
        if ($this->preview->reader(basename($path), false, true)[0] === null) {
            throw new GitReadException('Este arquivo é protegido pelo MadEditor.');
        }
        $file = $git->directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
        $detail = $this->detail($git, $path, $file, $state);
        if ($action === 'conflict-detail') {
            return $detail;
        }
        if (! hash_equals($detail['review'], $data['review'])) {
            throw new GitReadException('O conflito mudou. Confira os lados e o resultado antes de resolver novamente.');
        }
        $this->resolve($git, $project, $file, $input['root'], $detail, $data);

        return [
            'message' => 'Conflito resolvido e preparado · '.$path,
            'operation' => $state['operation'],
            'conflicts' => $git->read(['ls-files', '--unmerged', '-z']) !== '',
        ];
    }

    private function detail(GitReader $git, string $path, string $file, array $state): array
    {
        $entries = [];
        foreach (explode("\0", $git->read(['ls-files', '--unmerged', '-z', '--', $path])) as $row) {
            if ($row === '') {
                continue;
            }
            [$header, $name] = explode("\t", $row, 2);
            if ($name !== $path) {
                throw new GitReadException('Escolha um único arquivo em conflito.');
            }
            [$mode, $hash, $stage] = explode(' ', $header);
            $entries[(int) $stage] = compact('mode', 'hash');
        }
        if (! $entries) {
            throw new GitReadException('Este arquivo não está mais em conflito. Atualize o painel.');
        }
        $operation = $state['operation'];
        $rebase = $operation === 'Rebase';
        $incoming = match ($operation) {
            'Rebase' => 'REBASE_HEAD', 'Merge' => 'MERGE_HEAD',
            'Cherry-pick' => 'CHERRY_PICK_HEAD', 'Revert' => 'REVERT_HEAD', default => null,
        };
        $other = $incoming ? trim($git->read(['rev-parse', '--verify', $incoming], optional: true) ?? '') : '';
        $one = $this->comparison->pair($git, ['path' => $path, 'from' => 'base', 'to' => 'ours']);
        $two = $this->comparison->pair($git, ['path' => $path, 'from' => 'theirs', 'to' => 'disk']);
        $base = ['label' => 'Base comum'] + ($entries[1] ?? []) + $one['before'];
        $ours = ['label' => ($rebase ? 'Destino do rebase' : 'Atual').' · '.substr($state['head'] ?? '', 0, 8)]
            + ($entries[2] ?? []) + $one['after'];
        $theirs = ['label' => ($rebase ? 'Commit reaplicado' : 'Entrada').($other ? ' · '.substr($other, 0, 8) : '')]
            + ($entries[3] ?? []) + $two['before'];
        $result = ['label' => 'Resultado no disco'] + $two['after'];
        $modes = array_unique(array_column($entries, 'mode'));
        $regular = ! array_diff($modes, self::REGULAR);
        $digest = null;
        if (is_file($file) && ! is_link($file) && realpath($file) === $file) {
            $digest = @hash_file('sha256', $file);
            if (! $digest) {
                throw new GitReadException('Não foi possível conferir o resultado no disco.');
            }
            $result['mode'] = PHP_OS_FAMILY !== 'Windows' ? (is_executable($file) ? '100755' : '100644')
                : ($ours['mode'] ?? $theirs['mode'] ?? '100644');
        }
        $kind = match (true) {
            in_array('160000', $modes, true) => 'Submódulo',
            in_array('120000', $modes, true) => 'Link simbólico',
            ! isset($entries[1]) && isset($entries[2], $entries[3]) => 'Adicionado nos dois lados',
            ! isset($entries[2], $entries[3]) => 'Exclusão ou renomeação',
            count($modes) > 1 => 'Modo',
            isset($ours['notice']) || isset($theirs['notice']) => 'Binário ou não textual',
            default => 'Conteúdo',
        };
        $editable = $regular && $this->preview->reader(basename($path), true)[0] !== null
            && ! isset($result['notice']) && ! isset($ours['notice']) && ! isset($theirs['notice']);
        $canUseDisk = $regular && $digest && $result['text'] !== null && ! $this->markers($result['text']);
        $review = hash('sha256', serialize([$git->directory, $path, $entries, $operation, $state['head'], $other, $digest, $result['mode'] ?? null]));

        return compact('path', 'kind', 'operation', 'base', 'ours', 'theirs', 'result', 'review', 'editable', 'canUseDisk');
    }

    private function markers(string $text): bool
    {
        return (bool) preg_match('/(?:\A(?:\xEF\xBB\xBF)?|[\r\n])(?:<{7,}|>{7,}|\|{7,})(?:\s|$)/', $text);
    }

    /** A escolha de um lado completo preserva seu blob e modo, inclusive para binários ou ponteiros de submódulo. */
    private function resolve(GitReader $git, Project $project, string $file, string $root, array $detail, array $data): void
    {
        $git->guardWrite();
        $path = $detail['path'];
        $choice = $data['choice'];
        $submodule = $detail['kind'] === 'Submódulo';
        if (! $submodule && file_exists($file) && ! is_link($file) && ! ProjectFileWriter::canReplace($file)) {
            throw new GitReadException('Não é possível substituir este arquivo com segurança.');
        }
        if ($choice === 'delete') {
            if ($submodule) {
                // Só o ponteiro pertence ao projeto pai. Preserva os dados da cópia de trabalho do filho.
                $git->write(['update-index', '--force-remove', '--', $path]);
            } else {
                $git->write(['rm', '--force', '--', $path]);
            }

            return;
        }
        if (is_link($file)) {
            throw new GitReadException('A resolução não segue links simbólicos.');
        }
        if (in_array($choice, ['ours', 'theirs'], true)) {
            $entry = $detail[$choice];
            $mode = $entry['mode'] ?? null;
            if (! in_array($mode, [...self::REGULAR, '160000'], true)) {
                throw new GitReadException('O lado escolhido está ausente ou contém um link. Confira as opções de resolução.');
            }
            if ($mode !== '160000') {
                $git->write(['checkout', '--'.$choice, '--', $path]);
            }
            $git->write(['update-index', '-z', '--index-info'], $mode.' '.$entry['hash']."\t".$path."\0");

            return;
        }
        if ($choice === 'text') {
            if (! $detail['editable'] || $this->markers($data['text'])) {
                throw new GitReadException('Confira o formato e remova os marcadores de conflito antes de preparar.');
            }
            $this->save($project, $root, $path, $file, $detail['result']['text'], $data['text']);
        } elseif (! $detail['canUseDisk']) {
            throw new GitReadException('O arquivo do disco não está disponível ou ainda contém marcadores de conflito.');
        }
        $mode = $data['mode'] ?? $detail['result']['mode'] ?? $detail['ours']['mode'] ?? $detail['theirs']['mode'] ?? '100644';
        if (PHP_OS_FAMILY !== 'Windows' && is_executable($file) !== ($mode === '100755')) {
            $perms = fileperms($file) & 0777;
            if (! chmod($file, $mode === '100755' ? ($perms | 0111) : ($perms & ~0111))) {
                throw new GitReadException('Não foi possível ajustar o modo do arquivo.');
            }
        }
        $git->write(['add', '--chmod='.($mode === '100755' ? '+x' : '-x'), '--', $path]);
    }

    private function save(Project $project, string $root, string $path, string $file, ?string $original, string $text): void
    {
        $folder = dirname($root === '' ? $path : $root.'/'.$path);
        $folder = $folder === '.' ? '' : $folder;
        if ($original === null) {
            $response = $this->editor->create($project, $folder, basename($path), $text, true);
        } else {
            if (str_starts_with($original, "\u{FEFF}") && str_starts_with($text, "\u{FEFF}")) {
                $text = substr($text, 3);
            }
            $version = $this->texts->editVersion($project, $file, $original);
            $response = $this->editor->save($project, $folder, basename($path), $text, $version, true);
        }
        if (! $response->isSuccessful()) {
            throw new GitReadException('Não foi possível gravar o resultado. Confira o arquivo e tente novamente.');
        }
    }
}
