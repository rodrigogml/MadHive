<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use Opis\JsonSchema\Exceptions\SchemaException;
use Opis\JsonSchema\Validator;
use UnexpectedValueException;

/** Lê apenas o catálogo corporativo. Os schemas são compartilhados pelos documentos de uma mesma consulta. */
final class DefinitionFiles
{
    private readonly string $root;

    private readonly Validator $validator;

    private array $schemas = [];

    private array $enumerations = [];

    public function __construct(string $root)
    {
        $this->root = realpath($root) ?: throw new UnexpectedValueException('A pasta de definições corporativas está indisponível.');
        $this->validator = new Validator;
    }

    /** @return list<string> Arquivos JSON diretamente contidos no diretório solicitado. */
    public function entries(string $folder): array
    {
        $dir = $this->root.DIRECTORY_SEPARATOR.$folder;
        if (realpath($dir) !== $dir || ! is_dir($dir)) {
            return [];
        }

        return array_values(array_filter(@scandir($dir) ?: [], static fn (string $name) => str_ends_with($name, '.json')));
    }

    /**
     * @param  array  $origin  Recebe a definição original e os IDs das enumerações externas, se houver.
     *
     * @throws UnexpectedValueException Se o arquivo não corresponder ao contrato esperado.
     */
    public function read(string $file, string $kind, array &$origin = []): array
    {
        return $this->parse($file, $kind, $this->contents($file), $origin);
    }

    /** Confere também um candidato em memória, antes de substituir o arquivo original. */
    public function parse(string $file, string $kind, string $raw, array &$origin = []): array
    {
        $origin = [];
        $document = json_decode($raw);
        if (! is_object($document)) {
            throw new UnexpectedValueException("$file · Documento JSON inválido.");
        }

        $name = pathinfo($file, PATHINFO_FILENAME);
        $schema = match ($kind) {
            'card', 'navigation', 'enumeration' => $kind,
            default => throw new UnexpectedValueException('Tipo de definição inválido.'),
        };
        $path = "schemas/$schema.schema.json";
        $this->schemas[$schema] ??= json_decode($this->contents($path));
        if (! is_object($this->schemas[$schema])) {
            throw new UnexpectedValueException("$path · Schema inválido.");
        }
        try {
            if (! $this->validator->validate($document, $this->schemas[$schema])->isValid()) {
                throw new UnexpectedValueException("$file · A estrutura não corresponde ao contrato em $path.");
            }
        } catch (SchemaException $exception) {
            throw new UnexpectedValueException("$path · Não foi possível interpretar o schema.", previous: $exception);
        }

        $id = $document->id;
        if ($id !== $name) {
            throw new UnexpectedValueException("$file · O identificador $id diverge do nome do arquivo.");
        }

        $definition = json_decode($raw, true);
        if ($kind === 'card') {
            if (($document->answer->type ?? null) === 'matrix') {
                $ids = array_column($document->answer->dimensions, 'id');
                if (count($ids) !== count(array_unique($ids))) {
                    throw new UnexpectedValueException("$file · Cada eixo da matriz deve ter um identificador distinto.");
                }
            }
            $enumIds = [];
            $original = $definition['answer'];
            try {
                $definition['answer'] = $this->resolveEnumerations($original, $enumIds);
            } catch (UnexpectedValueException $error) {
                throw new UnexpectedValueException("$file · ".$error->getMessage(), previous: $error);
            }
            if ($enumIds) {
                $origin = ['sourceAnswer' => $original, 'enumerations' => array_keys($enumIds)];
            }
            // Preserve o tipo JSON da resposta, inclusive objetos vazios que virariam listas.
            foreach ($document->sufficiency->examples ?? [] as $index => $example) {
                $definition['sufficiency']['examples'][$index]['answer'] = $example->answer;
            }
        }

        return $definition;
    }

    /** Percorre apenas posições de schema. Nomes de propriedades, valores e exemplos são dados. */
    private function resolveEnumerations(array $schema, array &$enumIds): array
    {
        foreach (['enum', 'openEnum'] as $kind) {
            $id = $schema[$kind] ?? null;
            if (! is_string($id)) {
                continue;
            }
            // O schema do cartão já restringiu o identificador antes do acesso ao arquivo.
            $enum = $this->enumerations[$id] ??= $this->read("enumerations/$id.json", 'enumeration');
            $enumIds[$id] = true;
            $schema[$kind] = $enum['values'];
        }
        foreach (['items', 'cell'] as $key) {
            if (isset($schema[$key])) {
                $schema[$key] = $this->resolveEnumerations($schema[$key], $enumIds);
            }
        }
        foreach (['dimensions', 'properties', 'oneOf'] as $key) {
            foreach ($schema[$key] ?? [] as $name => $child) {
                $schema[$key][$name] = $this->resolveEnumerations($child, $enumIds);
            }
        }

        return $schema;
    }

    private function contents(string $file): string
    {
        $path = $this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file);
        if (realpath($path) !== $path || ! is_file($path) || ($raw = @file_get_contents($path)) === false) {
            throw new UnexpectedValueException("$file · Arquivo indisponível.");
        }

        return $raw;
    }
}
