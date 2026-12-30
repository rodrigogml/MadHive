<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use App\Knowledge\Exception\CardReviewChanged;
use Generator;
use UnexpectedValueException;

/** Prepara uma única troca de pergunta em memória. A verificação final e a gravação cabem ao publicador. */
final readonly class CardQuestionPublication
{
    public function __construct(private KnowledgeCatalog $catalog, private CardReview $reviews) {}

    /**
     * @return array{path:string,contents:string,replacement:string,module:string,version:string,nextRevision:string}
     *
     * @throws CardReviewChanged Se a comparação estiver obsoleta ou a origem não for inequívoca.
     */
    public function prepare(string $id, string $revision, string $before, string $question): array
    {
        if (! mb_check_encoding($question, 'UTF-8') || str_contains($question, "\0") || mb_trim($question) === '') {
            abort(422, 'Informe uma pergunta válida.');
        }

        clearstatcache(true);
        try {
            $catalog = $this->catalog->read();
            if ($catalog['warnings']) {
                throw new CardReviewChanged;
            }
            foreach ($catalog['modules'] as $module) {
                $index = array_search($id, array_column($module['cards'], 'id'), true);
                if ($index === false) {
                    continue;
                }
                $card = $module['cards'][$index];
                $current = $this->reviews->snapshot($catalog, $module, $card);
                if (! hash_equals($current['revision'], $revision) || ($card['question'] ?? null) !== $before) {
                    throw new CardReviewChanged;
                }
                if (mb_trim($before) === mb_trim($question)) {
                    abort(422, 'A pergunta proposta já corresponde à pergunta atual.');
                }

                return $this->candidate($catalog, $module, $index, $question);
            }
        } catch (UnexpectedValueException) {
            throw new CardReviewChanged;
        }

        throw new CardReviewChanged;
    }

    private function candidate(array $catalog, array $module, int $index, string $question): array
    {
        $root = realpath($this->catalog->root());
        if ($root === false || is_link(rtrim($this->catalog->root(), '/\\'))) {
            throw new CardReviewChanged;
        }
        $id = $module['id'];
        $file = "cards/$id.json";
        $folder = $root.DIRECTORY_SEPARATOR.'cards';
        $path = $folder.DIRECTORY_SEPARATOR.$id.'.json';
        $stat = @lstat($path);
        if (! $stat || $stat['nlink'] !== 1 || ! is_file($path) || is_link($path) || is_link($folder)
            || realpath($folder) !== $folder || realpath($path) !== $path) {
            throw new CardReviewChanged;
        }

        $files = new DefinitionFiles($root);
        $contents = @file_get_contents($path);
        if ($contents === false || $files->parse($file, 'module', $contents) !== $module) {
            throw new CardReviewChanged;
        }

        $replacement = $this->replace($contents, $module, $index, $question);
        $module['cards'][$index]['question'] = $question;
        if ($files->parse($file, 'module', $replacement) !== $module) {
            throw new CardReviewChanged;
        }

        return [
            'path' => $path, 'contents' => $contents, 'replacement' => $replacement,
            'module' => $id, 'version' => $module['version'],
            'nextRevision' => $this->reviews->snapshot($catalog, $module, $module['cards'][$index])['revision'],
        ];
    }

    /** Alinha as strings do JSON válido com os caminhos decodificados. Chaves duplicadas quebram essa correspondência. */
    private function replace(string $contents, array $module, int $index, string $question): string
    {
        $count = preg_match_all('/"(?:[^"\\\\]++|\\\\.)*+"/s', $contents, $tokens, PREG_OFFSET_CAPTURE);
        $position = 0;
        $token = null;
        foreach ($this->stringPaths($module) as $path) {
            if ($path === ['cards', $index, 'question']) {
                $token = $tokens[0][$position] ?? null;
            }
            $position++;
        }
        if ($count !== $position || $token === null) {
            throw new CardReviewChanged;
        }
        $literal = json_encode($question, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return substr_replace($contents, $literal, $token[1], strlen($token[0]));
    }

    /** Cada chave de objeto ocupa uma string no arquivo. Índices de listas e escalares não textuais não ocupam. */
    private function stringPaths(array $node, array $path = []): Generator
    {
        foreach ($node as $key => $value) {
            if (is_string($key)) {
                yield null;
            }
            if (is_string($value)) {
                yield [...$path, $key];
            } elseif (is_array($value)) {
                yield from $this->stringPaths($value, [...$path, $key]);
            }
        }
    }
}
