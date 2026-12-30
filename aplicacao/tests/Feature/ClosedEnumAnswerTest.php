<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\DefinitionFiles;
use App\Knowledge\Service\NavigationCatalog;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;
use UnexpectedValueException;

final class ClosedEnumAnswerTest extends TestCase
{
    private DefinitionFiles $files;

    private Validator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = new DefinitionFiles(base_path('../definitions'));
        $this->validator = new Validator;
    }

    private function resolve(array $answer, array &$origin = []): array
    {
        $path = 'cards/users.primary-actors.json';
        $card = $this->files->read($path, 'card');
        $card['answer'] = $answer;

        return $this->files->parse($path, 'card', json_encode($card, JSON_THROW_ON_ERROR), $origin)['answer'];
    }

    private function accepts(array $answer, mixed $value): bool
    {
        return $this->validator->validate($value, CardAnswerSchema::forValue($answer, $value))->isValid();
    }

    public function test_plain_lists_and_inline_maps_only_accept_their_codes(): void
    {
        $titles = ['cli' => 'Linha de comando', 'web' => 'Interface web'];
        foreach ([array_keys($titles), $titles] as $options) {
            $answer = $this->resolve(['type' => 'string', 'enum' => $options]);
            self::assertTrue($this->accepts($answer, 'web'));
            foreach (['Interface web', 'WEB', 'unknown', (object) ['other' => 'Outra'], null, false, 0, []] as $invalid) {
                self::assertFalse($this->accepts($answer, $invalid), json_encode($invalid));
            }
            self::assertSame($options, $answer['enum']);
        }
    }

    public function test_invalid_definitions_are_rejected_before_resolution(): void
    {
        $schema = json_decode(file_get_contents(base_path('../definitions/schemas/card.schema.json')));
        $card = json_decode(file_get_contents(base_path('../definitions/cards/users.primary-actors.json')));
        foreach ([null, [], ['web', 'web'], [' '], (object) [], ['WEB' => 'Web'], ['web' => ' '],
            '../unsafe', 'con.list', 'invalid id'] as $invalid) {
            $card->answer = (object) ['type' => 'string', 'enum' => $invalid];
            self::assertFalse($this->validator->validate($card, $schema)->isValid(), json_encode($invalid));
        }
        $card->answer = (object) ['type' => 'boolean', 'enum' => 'interaction.channels'];
        self::assertFalse($this->validator->validate($card, $schema)->isValid());
        $card->answer = (object) ['type' => 'string', 'enum' => 'interaction.channels', 'openEnum' => 'interaction.channels'];
        self::assertFalse($this->validator->validate($card, $schema)->isValid());
    }

    public function test_unresolved_id_cannot_be_used_as_a_value_schema(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->accepts(['type' => 'string', 'enum' => 'interaction.channels'], 'web');
    }

    public function test_closed_and_open_options_can_share_a_file_inside_nested_fields(): void
    {
        $source = [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'enum' => ['type' => 'array', 'items' => ['oneOf' => [
                    ['type' => 'string', 'enum' => 'interaction.channels'], ['type' => 'boolean'],
                ]]],
                'custom' => ['type' => 'string', 'openEnum' => 'interaction.channels'],
            ],
        ];
        $origin = [];
        $answer = $this->resolve($source, $origin);
        self::assertSame($source, $origin['sourceAnswer']);
        self::assertSame(['interaction.channels' => 1], $origin['enumerations']);
        self::assertSame($answer['properties']['custom']['openEnum'], $answer['properties']['enum']['items']['oneOf'][0]['enum']);
        $other = (object) ['other' => 'Painel'];
        self::assertTrue($this->accepts($answer, (object) ['enum' => ['web', true], 'custom' => $other]));
        self::assertFalse($this->accepts($answer, (object) ['enum' => [$other]]));
    }

    public function test_matrix_requires_labels_only_on_axes_with_titles_and_allows_pending_cells(): void
    {
        $answer = $this->resolve([
            'type' => 'matrix',
            'dimensions' => [
                ['id' => 'channel', 'title' => 'Canal', 'type' => 'string', 'enum' => 'interaction.channels'],
                ['id' => 'access', 'title' => 'Acesso', 'type' => 'string', 'enum' => ['read', 'write']],
            ],
            'cell' => ['type' => 'string', 'enum' => ['next' => 'Próxima entrega', 'future' => 'Entrega futura']],
        ]);
        $axis = (object) ['id' => 'channel', 'title' => 'Canal', 'values' => ['web']];
        $simple = (object) ['id' => 'access', 'title' => 'Acesso', 'values' => ['read', 'write']];
        $value = (object) ['type' => 'matrix', 'dimensions' => [$axis, $simple], 'cells' => [['next', null]]];
        self::assertFalse($this->accepts($answer, $value));
        $axis->labels = (object) ['web' => 'Web'];
        self::assertFalse($this->accepts($answer, $value));
        $axis->labels = (object) ['web' => 'Interface web', 'cli' => 'Linha de comando'];
        self::assertFalse($this->accepts($answer, $value));
        unset($axis->labels->cli);
        self::assertTrue($this->accepts($answer, $value));
        foreach (['Próxima entrega', (object) ['other' => 'Outra'], 'unknown'] as $invalid) {
            $value->cells[0][0] = $invalid;
            self::assertFalse($this->accepts($answer, $value));
        }
        $value->cells[0][0] = 'future';
        $simple->labels = (object) ['read' => 'Leitura', 'write' => 'Escrita'];
        self::assertFalse($this->accepts($answer, $value));
    }

    public function test_changing_a_shared_title_changes_the_review_and_preserves_the_reference(): void
    {
        $disk = Storage::fake('closed-enum');
        File::copyDirectory(base_path('../definitions/schemas'), $disk->path('schemas'));
        $card = $this->files->read('cards/users.primary-actors.json', 'card');
        $card['answer'] = ['type' => 'string', 'enum' => 'modes'];
        $disk->put('cards/users.primary-actors.json', json_encode($card));
        $disk->put('navigation/users.json', file_get_contents(base_path('../definitions/navigation/users.json')));
        $path = 'enumerations/modes.json';
        $source = ['id' => 'modes', 'version' => 1, 'title' => 'Modos', 'values' => ['web' => 'Web']];
        $disk->put($path, json_encode($source));
        $catalog = new NavigationCatalog($disk->path(''));
        $loaded = $catalog->read()['cards'][0];
        self::assertSame($card['answer'], $loaded['sourceAnswer']);
        self::assertSame($source['values'], $loaded['answer']['enum']);
        $source['values']['web'] = 'Navegador';
        $disk->put($path, json_encode($source));
        self::assertNotSame($loaded['reviewRevision'], $catalog->review($card['id'])['revision']);
        $disk->delete($path);
        $result = $catalog->read();
        self::assertSame([], $result['cards']);
        self::assertStringContainsString($path, $result['warnings'][0]);
    }
}
