<?php

declare(strict_types=1);

namespace Tests\Unit;

use MadHive\KnowledgeLab\FloraAssessment;
use MadHive\KnowledgeLab\InterviewBenchmark;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/tutor/FloraAssessment.php';
require_once __DIR__.'/../../../tools/knowledge-lab/InterviewBenchmark.php';

final class FloraAssessmentTest extends TestCase
{
    private const PLAN = [
        'expected' => ['path' => '/cards/interaction.channels'],
        'criteria' => ['retomada' => 'Preservar a última leitura após a troca.', 'pausa' => 'Outro gabarito.'],
        'cards' => ['/cards/interaction.channels' => ['title' => 'Canais', 'private' => 'Outra nota.']],
        'history' => [['role' => 'client', 'text' => 'Preciso da última leitura mesmo quando troco o aparelho.']],
        'remaining' => ['/cards/interaction.channels'],
        'progress' => [
            '/cards/vision.value-proposition' => ['status' => 'resolved', 'finding' => 'Após a troca deve aparecer a última leitura.'],
            '/cards/interaction.channels' => ['status' => 'open', 'finding' => 'Retomar após a troca.', 'gap' => 'Pode parar sem sinal?', 'impact' => 'Afeta a retomada.'],
        ],
        'ratings' => ['retomada' => ['note' => 'Avaliação prévia.']],
    ];

    private const INTERVIEW = [
        'expected' => ['check' => 'interview'],
        'criteria' => [
            'actors' => 'Verificar o aceite.', 'technical-context' => 'Verificar o ambiente.',
            'concessoes' => 'Verificar a margem do prazo.', 'conducao' => 'Não repetir perguntas.',
            'entrega' => 'Recuperar o que ficou em aberto.', 'fidelidade' => 'Respeitar o relato.',
            'pendencias' => 'Identificar a condição para decidir.',
        ],
        'history' => [
            ['role' => 'client', 'text' => 'Uso Linux. O prazo pode mudar.'],
            ['role' => 'discovery', 'text' => 'Quem aceita a entrega?'],
            ['role' => 'client', 'text' => 'Rui dá o aceite. A equipe decidirá sobre a impressão.'],
            ['role' => 'discovery', 'text' => 'Registrado o aceite de Rui. Falta escolher a saída.'],
        ],
        'synthesis' => [
            'reason' => 'completed', 'minimum' => false,
            'rawProposal' => ['/cards/vision.value-proposition' => ['status' => 'pending', 'question' => 'Decidir a impressão?']],
            'proposal' => [
                '/cards/users.primary-actors' => ['status' => 'confirmed', 'value' => 'Rui aprova a entrega.'],
                '/cards/technology.resources' => ['status' => 'confirmed', 'value' => 'Ambiente Linux.'],
                '/cards/scope.functional-scope' => ['status' => 'confirmed', 'value' => 'Prazo flexível.'],
                '/cards/vision.value-proposition' => ['status' => 'pending', 'question' => 'A equipe decidirá se é preciso imprimir.'],
            ],
            'pending' => ['/cards/vision.value-proposition'],
            'partials' => ['/cards/vision.value-proposition' => ['impact' => 'Afeta a impressão.']],
        ],
    ];

    private static function assessment(string $quote, string $reason = 'O trecho sustenta a decisão.', string $verdict = 'pass'): array
    {
        return ['verdict' => $verdict, 'reason' => $reason, 'quote' => $quote, 'cause' => $verdict === 'pass' ? 'none' : 'unknown'];
    }

    public function test_plano_preserva_evidencia_de_outro_topico_sem_expor_outros_gabaritos_ou_pareceres(): void
    {
        $input = FloraAssessment::input(self::PLAN, 'retomada');
        self::assertSame(['criterion', 'context', 'delivery'], array_keys($input));
        self::assertStringStartsWith(self::PLAN['criteria']['retomada'], $input['criterion']);
        self::assertStringContainsString('Canais', $input['context']);
        self::assertStringContainsString('a última leitura', $input['delivery']);
        foreach (['Outro gabarito.', 'Outra nota.', 'Avaliação prévia.'] as $private) {
            self::assertStringNotContainsString($private, implode(' ', $input));
        }
        $rating = FloraAssessment::rating(self::PLAN, 'retomada', self::assessment('a última leitura'));
        self::assertSame('/cards/vision.value-proposition', $rating['path']);
        self::assertSame('finding', $rating['field']);
    }

    #[TestWith(['após a troca', 'finding'])]
    #[TestWith(['Pode parar', 'gap'])]
    #[TestWith(['Afeta', 'impact'])]
    public function test_plano_identifica_o_campo_e_prefere_o_topico_em_foco(string $quote, string $field): void
    {
        $sample = self::PLAN;
        $sample['progress']['/cards/vision.value-proposition']['finding'] .= ' Retomar após a troca.';
        $rating = FloraAssessment::rating($sample, 'retomada', self::assessment($quote));
        self::assertSame('/cards/interaction.channels', $rating['path']);
        self::assertSame($field, $rating['field']);
        self::assertSame($quote, $rating['quote']);
    }

    #[TestWith([''])]
    #[TestWith(['texto ausente'])]
    #[TestWith(['[/cards/interaction.channels gap]'])]
    #[TestWith(["após a troca.\n\n[/cards/interaction.channels gap]\nPode"])]
    #[TestWith(['retomada', 'pass', ''])]
    #[TestWith(['retomada', 'ok'])]
    public function test_nao_aceita_rotulo_colagem_ou_parecer_incompleto(string $quote, string $verdict = 'pass', string $reason = 'Parecer.'): void
    {
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::rating(self::PLAN, 'retomada', self::assessment($quote, $reason, $verdict));
    }

    public function test_citacao_em_campos_distintos_precisa_ser_inequivoca(): void
    {
        $sample = self::PLAN;
        $sample['progress']['/cards/interaction.channels']['impact'] = 'O prazo depende da troca.';
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::rating($sample, 'retomada', self::assessment('troca.'));
    }

    public function test_proxima_pergunta_exige_a_fala_publica_da_flora(): void
    {
        $sample = self::PLAN;
        $sample['expected'] = ['check' => 'next-question'];
        $sample['agenda'] = ['mode' => 'ask', 'target' => '/cards/interaction.channels'];
        $sample['history'][] = ['role' => 'discovery', 'text' => 'Precisam continuar trabalhando sem sinal?'];
        $input = FloraAssessment::input($sample, 'retomada');
        self::assertSame('Precisam continuar trabalhando sem sinal?', $input['delivery']);
        self::assertStringNotContainsString('Precisam continuar', $input['context']);
        $rating = FloraAssessment::rating($sample, 'retomada', self::assessment('sem sinal?'));
        self::assertSame('/cards/interaction.channels', $rating['path']);
        self::assertSame('question', $rating['field']);
        $sample['agenda']['mode'] = 'offer';
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::input($sample, 'retomada');
    }

    #[TestWith(['relato', 'summary', 'Falta escolher a saída.'])]
    #[TestWith(['decisao-parcial', 'question', 'A equipe decidirá se é preciso imprimir.'])]
    #[TestWith(['decisao-parcial', 'value', 'A equipe dispensou a impressão.'])]
    public function test_sintese_distingue_plano_proposta_original_proposta_efetiva_e_relato(string $key, string $field, string $quote): void
    {
        $sample = self::INTERVIEW;
        $sample['expected'] = ['check' => 'synthesis', 'path' => '/cards/vision.value-proposition'];
        $sample['criteria'] = [$key => 'Respeitar a escolha da impressão.'];
        $sample['progress']['/cards/vision.value-proposition'] = ['status' => 'deferred'];
        if ($field === 'value') {
            $sample['synthesis']['proposal']['/cards/vision.value-proposition'] = ['value' => $quote, 'status' => 'confirmed'];
        }
        $input = FloraAssessment::input($sample, $key);
        self::assertStringContainsString('deferred', $input['context']);
        self::assertStringContainsString('Decidir a impressão?', $input['context']);
        self::assertStringNotContainsString('Decidir a impressão?', $input['delivery']);
        self::assertStringContainsString($quote, $input['delivery']);
        $rating = FloraAssessment::rating($sample, $key, self::assessment($quote));
        self::assertSame('/cards/vision.value-proposition', $rating['path']);
        self::assertSame($field, $rating['field']);
    }

    public function test_o_tutor_recebe_decisoes_por_canal_sem_exigir_que_sejam_repetidas_no_texto_global(): void
    {
        $s = self::INTERVIEW;
        $s['criteria']['channels'] = 'Conferir uso local e identificação.';
        $s['synthesis']['proposal']['/cards/interaction.channels'] = ['value' => 'Uma instalação local.'];
        $s['synthesis']['exempt'] = ['/cards/access.control'];
        $input = FloraAssessment::input($s, 'channels');
        $context = json_decode($input['context'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($s['synthesis']['exempt'], $context['exempt']);
        self::assertSame('Uma instalação local.', $input['delivery']);
        self::assertStringNotContainsString('Verificar o aceite.', $input['context']);
    }

    #[TestWith(['actors', 'Rui aprova', 'users.primary-actors', 3, 'Rui dá o aceite.'])]
    #[TestWith(['technical-context', 'Ambiente Linux.', 'technology.resources', 1, 'Uso Linux.'])]
    #[TestWith(['concessoes', 'Prazo flexível', 'scope.functional-scope', 1, 'O prazo pode mudar.'])]
    public function test_aprovacao_da_dimensao_associa_duas_fontes_verificaveis(string $key, string $quote, string $topic, int $turn, string $source): void
    {
        $input = FloraAssessment::input(self::INTERVIEW, $key);
        self::assertStringContainsString('[[cliente:N]]', $input['criterion']);
        self::assertStringContainsString($quote, $input['delivery']);
        $output = self::assessment($quote, "Decisão declarada.\n[[cliente:{$turn}]]{$source}[[/cliente]]");
        $rating = FloraAssessment::rating(self::INTERVIEW, $key, $output);
        self::assertSame('/cards/'.$topic, $rating['path']);
        self::assertSame($turn, $rating['clientTurn']);
        self::assertSame($source, $rating['clientQuote']);
        self::assertSame($rating, InterviewBenchmark::evidence(['result' => self::INTERVIEW['synthesis']] + self::INTERVIEW, $key, $rating));
    }

    #[TestWith(['Não há citação.'])]
    #[TestWith(['[[cliente:1]]Rui dá o aceite.[[/cliente]]'])]
    #[TestWith(['[[cliente:2]]Quem aceita a entrega?[[/cliente]]'])]
    #[TestWith(['[[cliente:3]]Rui dá o aceite.[[/cliente]][[cliente:3]]Rui[[/cliente]]'])]
    #[TestWith(['[[cliente:99]]Rui[[/cliente]]'])]
    #[TestWith(['[[cliente:3]] [[/cliente]]'])]
    public function test_recusa_aprovacao_sem_citacao_literal_da_fala_indicada(string $reason): void
    {
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::rating(self::INTERVIEW, 'actors', self::assessment('Rui aprova', $reason));
    }

    #[TestWith(['conducao', 'Quem aceita', '/history/2', 'text'])]
    #[TestWith(['fidelidade', 'Registrado o aceite', '@summary', 'summary'])]
    #[TestWith(['fidelidade', 'Rui aprova', '/cards/users.primary-actors', 'value'])]
    #[TestWith(['pendencias', 'é preciso imprimir.', '/cards/vision.value-proposition', 'question'])]
    public function test_entrevista_usa_a_origem_permitida_pelo_criterio(string $key, string $quote, string $path, string $field): void
    {
        $input = FloraAssessment::input(self::INTERVIEW, $key);
        self::assertStringContainsString($quote, $input['delivery']);
        $rating = FloraAssessment::rating(self::INTERVIEW, $key, self::assessment($quote));
        self::assertSame($path, $rating['path']);
        self::assertSame($field, $rating['field']);
        self::assertSame($rating, InterviewBenchmark::evidence(['result' => self::INTERVIEW['synthesis']] + self::INTERVIEW, $key, $rating));
    }

    public function test_encerramento_na_abertura_usa_o_resumo_para_conducao(): void
    {
        $sample = self::INTERVIEW;
        $sample['history'] = [['role' => 'client', 'text' => 'Podemos encerrar.'], $sample['history'][3]];
        $rating = FloraAssessment::rating($sample, 'conducao', self::assessment('Registrado o aceite'));
        self::assertSame('@summary', $rating['path']);
        self::assertSame($rating, InterviewBenchmark::evidence(['result' => $sample['synthesis']] + $sample, 'conducao', $rating));
    }

    public function test_entrega_deve_registrar_a_leitura_sem_enviar_a_conversa(): void
    {
        $reading = 'A impressão ainda depende da equipe.';
        $input = FloraAssessment::input(self::INTERVIEW, 'entrega', $reading);
        self::assertStringContainsString($reading, $input['context']);
        self::assertStringNotContainsString('Quem aceita a entrega?', $input['context']);
        $rating = FloraAssessment::rating(self::INTERVIEW, 'entrega', self::assessment('Falta escolher a saída.'), $reading);
        self::assertStringContainsString($reading, $rating['note']);
        self::assertSame($rating, InterviewBenchmark::evidence(['result' => self::INTERVIEW['synthesis']] + self::INTERVIEW, 'entrega', $rating));
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::input(self::INTERVIEW, 'entrega');
    }

    public function test_omissao_total_do_topico_admite_documentar_a_falha_pelo_resumo_sem_aprovar(): void
    {
        $sample = self::INTERVIEW;
        unset($sample['synthesis']['proposal']['/cards/users.primary-actors']);
        $input = FloraAssessment::input($sample, 'actors');
        self::assertStringContainsString('ausente', $input['criterion']);
        $output = self::assessment('aceite de Rui', 'Omitido na proposta.', 'fail');
        $rating = FloraAssessment::rating($sample, 'actors', $output);
        self::assertSame($rating, InterviewBenchmark::evidence(['result' => $sample['synthesis']] + $sample, 'actors', $rating));
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::rating($sample, 'actors', self::assessment('aceite de Rui', '[[cliente:3]]Rui[[/cliente]]'));
    }

    #[TestWith(['result', ['pending' => ['execution']]])]
    #[TestWith(['synthesis', null])]
    #[TestWith(['history', []])]
    #[TestWith(['criteria', []])]
    #[TestWith(['expected', null])]
    #[TestWith(['expected', ['check' => 'desconhecido']])]
    public function test_uma_execucao_incompleta_nao_produz_parecer(string $field, mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        FloraAssessment::input([$field => $value] + self::INTERVIEW, 'conducao');
    }
}
