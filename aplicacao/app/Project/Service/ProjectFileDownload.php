<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnexpectedValueException;
use ZipArchive;

/** Entrega o arquivo original ou prepara um ZIP temporário com as árvores selecionadas. */
final class ProjectFileDownload
{
    private const HEADERS = ['X-Content-Type-Options' => 'nosniff'];

    public function __construct(private ProjectDirectory $directories, private ProjectFileSelection $selection) {}

    /**
     * A busca mantém o caminho de cada resultado a partir da raiz. Em uma pasta, o ZIP começa na seleção.
     *
     * @param  list<array{path:string,name:string}>  $entries
     *
     * @throws ValidationException Se a seleção for inválida ou não for possível gravar o ZIP (HTTP 422).
     * @throws UnexpectedValueException Se algum item não puder ser lido diretamente no projeto (HTTP 403).
     */
    public function prepare(string $root, array $entries, bool $preserveParents = true): BinaryFileResponse
    {
        $items = $this->selection->resolve($root, $entries);
        if (count($items) === 1 && $items[0]['type'] === 'file') {
            $file = $this->localPath($root, $items[0]);
            $this->requireFile($file);

            return response()->download($file, $items[0]['name'], self::HEADERS);
        }

        $temporary = @tempnam(sys_get_temp_dir(), 'madhive-zip-');
        if ($temporary === false) {
            $this->unavailable();
        }
        $prepared = false;
        try {
            $zip = new ZipArchive;
            if (@$zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
                $this->unavailable();
            }
            foreach ($items as $item) {
                $path = $this->localPath($root, $item);
                $name = $preserveParents ? $this->relativeName($item) : $item['name'];
                $this->add($zip, $path, $name, $item['type']);
                if ($item['type'] === 'directory') {
                    foreach ($this->directories->projectTree($path, strict: true) as $child) {
                        $this->add($zip, $this->localPath($path, $child), $name.'/'.$this->relativeName($child), $child['type']);
                    }
                }
            }
            if (! @$zip->close()) {
                $this->unavailable();
            }
            clearstatcache(true, $temporary);
            $filename = count($items) === 1 ? $items[0]['name'].'.zip' : 'arquivos.zip';
            $response = response()->download($temporary, $filename, ['Content-Type' => 'application/zip'] + self::HEADERS)
                ->deleteFileAfterSend();
            $prepared = true;

            return $response;
        } finally {
            if (! $prepared) {
                unset($zip);
                @unlink($temporary);
            }
        }
    }

    private function relativeName(array $item): string
    {
        return $item['path'] === '' ? $item['name'] : $item['path'].'/'.$item['name'];
    }

    private function localPath(string $root, array $item): string
    {
        return $this->directories->projectFolder($root, $this->relativeName($item));
    }

    private function add(ZipArchive $zip, string $path, string $name, string $type): void
    {
        if ($type === 'directory') {
            if (! $zip->addEmptyDir($name)) {
                $this->unavailable();
            }

            return;
        }
        $this->requireFile($path);
        if (! @$zip->addFile($path, $name)) {
            $this->unavailable();
        }
    }

    private function requireFile(string $path): void
    {
        clearstatcache(true, $path);
        if (@realpath($path) !== $path || @is_link($path) || ! @is_file($path) || ! @is_readable($path)) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['items' => 'Não foi possível preparar o ZIP da seleção.']);
    }
}
