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

    /** @return list<string> Arquivos de um diretório conhecido pelo serviço, sem descer em extensões de projetos. */
    public function entries(string $folder): array
    {
        $dir = $this->root.DIRECTORY_SEPARATOR.$folder;
        if (realpath($dir) !== $dir || ! is_dir($dir)) {
            return [];
        }

        return array_values(array_filter(@scandir($dir) ?: [], static fn (string $name) => str_ends_with($name, '.json')));
    }

    /**
     * @param  array  $origin  Recebe a definição original e as versões das enumerações externas, se houver.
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
        if ($kind === 'template') {
            if (! is_string($document->title ?? null) || trim($document->title) === ''
                || ! is_string($document->context ?? null) || trim($document->context) === ''
                || ! is_object($document->answers ?? null) || ! (array) $document->answers) {
                throw new UnexpectedValueException("$file · Verifique o título, o contexto e as respostas do template.");
            }

            return ['id' => $name, 'title' => $document->title, 'context' => $document->context, 'answers' => (array) $document->answers];
        }

        // O índice antigo fixa a versão do módulo virtual. A versão inteira do cartão é independente.
        if ($kind === 'module' && ! property_exists($document, 'kind')) {
            $card = $this->parse($file, 'card', $raw);

            return [
                'kind' => 'module', 'id' => $card['id'], 'version' => '0.1',
                'title' => $card['title'], 'cards' => [$card],
            ];
        }
        $schema = match ($kind) {
            'knowledge', 'dimension' => 'knowledge',
            'card', 'navigation', 'enumeration' => $kind,
            default => 'repertoire',
        };
        $path = "schemas/$schema.schema.json";
        $this->schemas[$schema] ??= json_decode($this->contents($path));
        if (! is_object($this->schemas[$schema])) {
            throw new UnexpectedValueException("$path · Schema inválido.");
        }
        // JSON Schema aceita 1.0 como inteiro. Os arquivos atuais exigem a escrita sem ponto.
        $validHeader = in_array($kind, ['card', 'navigation', 'enumeration'], true)
            ? is_int($document->version ?? null)
            : ($document->kind ?? null) === $kind;
        try {
            if (! $validHeader || ! $this->validator->validate($document, $this->schemas[$schema])->isValid()) {
                throw new UnexpectedValueException("$file · A estrutura não corresponde ao contrato em $path.");
            }
        } catch (SchemaException $exception) {
            throw new UnexpectedValueException("$path · Não foi possível interpretar o schema.", previous: $exception);
        }

        // A extensão fica na pasta do produto e recebe o nome do trabalho que ela complementa.
        $id = $kind === 'extension' ? $document->work : ($document->id ?? $document->work ?? $name);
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
            $versions = [];
            $original = $definition['answer'];
            try {
                $definition['answer'] = $this->resolveEnumerations($original, $versions);
            } catch (UnexpectedValueException $error) {
                throw new UnexpectedValueException("$file · ".$error->getMessage(), previous: $error);
            }
            if ($versions) {
                $origin = ['sourceAnswer' => $original, 'enumerations' => $versions];
            }
            // Preserve o tipo JSON da resposta, inclusive objetos vazios que virariam listas.
            foreach ($document->sufficiency->examples ?? [] as $index => $example) {
                $definition['sufficiency']['examples'][$index]['answer'] = $example->answer;
            }
        }

        return $definition;
    }

    /** Percorre apenas posições de schema. Nomes de propriedades, valores e exemplos são dados. */
    private function resolveEnumerations(array $schema, array &$versions): array
    {
        foreach (['enum', 'openEnum'] as $kind) {
            $id = $schema[$kind] ?? null;
            if (! is_string($id)) {
                continue;
            }
            // O schema do cartão já restringiu o identificador antes do acesso ao arquivo.
            $enum = $this->enumerations[$id] ??= $this->read("enumerations/$id.json", 'enumeration');
            $versions[$id] = $enum['version'];
            $schema[$kind] = $enum['values'];
        }
        foreach (['items', 'cell'] as $key) {
            if (isset($schema[$key])) {
                $schema[$key] = $this->resolveEnumerations($schema[$key], $versions);
            }
        }
        foreach (['dimensions', 'properties', 'oneOf'] as $key) {
            foreach ($schema[$key] ?? [] as $name => $child) {
                $schema[$key][$name] = $this->resolveEnumerations($child, $versions);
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
