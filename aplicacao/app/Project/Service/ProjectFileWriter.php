<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use UnexpectedValueException;

/** Grava um único item em uma pasta existente, sem substituir o conteúdo de outro item. */
final class ProjectFileWriter
{
    public function __construct(private ProjectDirectory $directories) {}

    /**
     * @throws ConflictHttpException Se já houver um item com o nome informado (HTTP 409).
     * @throws ValidationException Se o nome for inválido ou a criação falhar (HTTP 422).
     * @throws UnexpectedValueException Se a pasta de destino estiver inacessível (HTTP 403).
     */
    public function folder(string $root, string $path, string $name): string
    {
        $this->validateName($name, 'name');
        $parent = $this->directories->projectFolder($root, $path);
        $this->directories->entriesAt($parent);
        $destination = $this->child($parent, $name);
        $this->requireAvailable($destination);
        if (! @mkdir($destination, 0700)) {
            throw ValidationException::withMessages(['name' => 'Não foi possível criar a pasta. Confira o nome e a permissão de escrita.']);
        }

        return $name;
    }

    /**
     * Aceita mudanças apenas de caixa também no Windows, desde que o novo nome identifique o mesmo item.
     *
     * @throws ConflictHttpException Se o destino já existir (HTTP 409).
     * @throws ValidationException Se a seleção ou a renomeação for inválida (HTTP 422).
     * @throws UnexpectedValueException Se a pasta estiver inacessível (HTTP 403).
     */
    public function rename(string $root, string $path, string $name, string $newName): string
    {
        $this->validateName($newName, 'newName');
        $parent = $this->directories->projectFolder($root, $path);
        $entries = array_column($this->directories->entriesAt($parent), 'type', 'name');
        if (! isset($entries[$name])) {
            throw ValidationException::withMessages(['name' => 'O item não está mais disponível. Atualize a lista.']);
        }
        if ($name === $newName) {
            return $name;
        }

        $source = $this->child($parent, $name);
        $destination = $this->child($parent, $newName);
        if ($entries[$name] === 'file') {
            $this->protectWebRoot($parent, $newName, 'newName');
        }
        $caseOnly = PHP_OS_FAMILY === 'Windows' && ! isset($entries[$newName])
            && mb_strtolower($newName) === mb_strtolower($name);
        if (! $caseOnly) {
            $this->requireAvailable($destination);
        }
        if (! @rename($source, $destination)) {
            throw ValidationException::withMessages(['newName' => 'Não foi possível renomear o item. Confira o nome e a permissão de escrita.']);
        }

        return $newName;
    }

    /**
     * Reserva o nome com criação exclusiva. Uma falha na transferência remove apenas o arquivo recém-criado.
     *
     * @throws ConflictHttpException Se o destino já existir (HTTP 409).
     * @throws ValidationException Se o nome ou a gravação for inválida (HTTP 422).
     * @throws UnexpectedValueException Se a pasta estiver inacessível (HTTP 403).
     */
    public function upload(string $root, string $path, UploadedFile $file): string
    {
        $name = $file->getClientOriginalPath();
        $destination = $this->destination($root, $path, $name, 'file');
        $this->requireAvailable($destination);
        $input = @fopen($file->getPathname(), 'rb');
        if (! $input) {
            throw ValidationException::withMessages(['file' => 'Não foi possível ler o arquivo enviado.']);
        }
        try {
            $output = @fopen($destination, 'xb');
            if (! $output) {
                throw ValidationException::withMessages(['file' => 'Não foi possível criar o arquivo. Confira o nome e a permissão de escrita.']);
            }
            $complete = false;
            try {
                $complete = @stream_copy_to_stream($input, $output) === $file->getSize() && @fflush($output);
            } finally {
                if (! @fclose($output) || ! $complete) {
                    @unlink($destination);
                    throw ValidationException::withMessages(['file' => 'Não foi possível gravar todo o arquivo.']);
                }
            }
        } finally {
            fclose($input);
        }

        return $name;
    }

    /** Valida a pasta e o nome. Cabe ao chamador reservar o destino exclusivamente na hora da criação. */
    public function destination(string $root, string $path, string $name, string $field = 'name'): string
    {
        $this->validateName($name, $field);
        $parent = $this->directories->projectFolder($root, $path);
        $this->directories->entriesAt($parent);
        $this->protectWebRoot($parent, $name, $field);

        return $this->child($parent, $name);
    }

    private function validateName(string $name, string $field): void
    {
        $reserved = PHP_OS_FAMILY === 'Windows'
            && preg_match('/^(?:con|prn|aux|nul|com[1-9¹²³]|lpt[1-9¹²³]) *(?:\.|$)/iu', $name);
        if (! $this->directories->projectEntryName($name) || trim($name) === '' || mb_strlen($name) > 255 || $reserved) {
            throw ValidationException::withMessages([$field => 'Use um nome válido, sem caminho, com até 255 caracteres.']);
        }
    }

    private function child(string $parent, string $name): string
    {
        return rtrim($parent, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$name;
    }

    private function requireAvailable(string $path): void
    {
        clearstatcache(true, $path);
        if (@lstat($path) !== false) {
            throw new ConflictHttpException('Já existe um item com esse nome na pasta.');
        }
    }

    /** Não desmonta hard links nem substitui um arquivo protegido usando apenas a permissão da pasta. */
    public static function canReplace(string $file): bool
    {
        clearstatcache(true);
        $stat = @lstat($file);
        $folder = dirname($file);

        return $stat && ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1
            && ($stat['mode'] & 0222) && (@fileperms($folder) & 0222)
            && ! is_link($file) && @realpath($file) === $file && is_writable($file) && is_writable($folder)
            && ! self::protectedWebFile($folder, basename($file));
    }

    private function protectWebRoot(string $parent, string $name, string $field): void
    {
        if (self::protectedWebFile($parent, $name)) {
            throw ValidationException::withMessages([$field => 'O diretório público do MadHive não aceita scripts nem arquivos de configuração do servidor.']);
        }
    }

    /** O próprio MadHive pode estar entre os projetos cadastrados no servidor. */
    private static function protectedWebFile(string $parent, string $name): bool
    {
        $public = realpath(public_path());
        if ($public === false) {
            return false;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $public = mb_strtolower($public);
            $parent = mb_strtolower($parent);
        }

        return ($parent === $public || str_starts_with($parent, $public.DIRECTORY_SEPARATOR))
            && preg_match('/(?:\.(?:php\d*|phtml|phar)|^\.htaccess|^\.user\.ini|^web\.config)$/i', $name);
    }
}
