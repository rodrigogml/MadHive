<?php

declare(strict_types=1);

namespace Tests\Unit;

use MadHive\KnowledgeLab\BriefingSynthesis;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/BriefingSynthesis.php';

final class BriefingSynthesisTest extends TestCase
{
    private const PATH = '/cards/vision.value-proposition';

    private const REUSE = '/cards/technology.resources';

    private const QUOTE = 'precisa funcionar sem internet';

    private const PROGRESS = [
        'status' => 'open', 'finding' => 'A consulta ao catálogo deve funcionar offline.',
        'gap' => 'Por quanto tempo os dados podem ficar desatualizados?',
        'impact' => 'Define a frequência da sincronização.',
    ];

    private const PENDING = ['status' => 'pending', 'question' => 'Qual é a tolerância ao atraso?'];

    private const CONFIRMED = ['status' => 'confirmed', 'value' => 'A consulta é offline.', 'source' => self::QUOTE];

    private const STATE = [
        'cards' => [self::PATH => ['current' => self::PENDING, 'requirement' => 'required']],
        'history' => [
            ['role' => 'client', 'text' => 'A consulta ao catálogo precisa funcionar sem internet.'],
            ['role' => 'discovery', 'text' => 'A consulta precisa funcionar sem internet por um dia?'],
        ],
        'progress' => [self::PATH => self::PROGRESS],
        'sources' => [self::PATH => [['turn' => 1, 'quote' => self::QUOTE]]],
        'result' => [
            'reason' => 'pause', 'pending' => [self::PATH], 'minimum' => false,
            'changes' => [], 'exempt' => [],
        ],
    ];

    #[TestWith(['open', self::PENDING])]
    #[TestWith(['deferred', self::PENDING])]
    #[TestWith(['open', null])]
    #[TestWith(['deferred', self::CONFIRMED])]
    public function test_achado_documentado_compoe_a_pergunta_sem_resolver_a_pendencia(string $status, ?array $decision): void
    {
        $state = self::STATE;
        $state['progress'][self::PATH]['status'] = $status;
        $raw = $decision === null ? [] : [self::PATH => $decision];
        $result = BriefingSynthesis::compose($state, $raw);

        self::assertSame($raw, $result['rawProposal']);
        self::assertSame($state['result'], array_intersect_key($result, $state['result']));
        $partial = $result['partials'][self::PATH];
        foreach ($state['progress'][self::PATH] as $key => $value) {
            self::assertSame($value, $partial[$key]);
        }
        $effective = $result['proposal'][self::PATH];
        self::assertSame('pending', $effective['status']);
        self::assertStringContainsString(self::PROGRESS['finding'], $effective['question']);
        self::assertStringContainsString($decision['question'] ?? self::PROGRESS['gap'], $effective['question']);
        self::assertStringContainsString(self::QUOTE, $effective['source']);
        self::assertValidDecision($effective);
    }

    #[TestWith([null, 1, self::QUOTE])]
    #[TestWith([' ', 1, self::QUOTE])]
    #[TestWith([self::PROGRESS['finding'], null, null])]
    #[TestWith([self::PROGRESS['finding'], 1, 'uma semana offline'])]
    #[TestWith([self::PROGRESS['finding'], 1, ' '])]
    #[TestWith([self::PROGRESS['finding'], 2, self::QUOTE])]
    #[TestWith([self::PROGRESS['finding'], 9, self::QUOTE])]
    public function test_sem_achado_ou_citacao_literal_do_cliente_nao_anexa_parcial(?string $finding, ?int $turn, ?string $quote): void
    {
        $state = self::STATE;
        $state['progress'][self::PATH]['finding'] = $finding;
        $state['sources'][self::PATH] = $turn === null ? [] : [compact('turn', 'quote')];
        $result = BriefingSynthesis::compose($state, [self::PATH => self::PENDING]);

        self::assertSame([], $result['partials']);
        self::assertSame(self::PENDING, $result['proposal'][self::PATH]);
    }

    public function test_confirmacao_sem_evidencia_permanece_pendente(): void
    {
        $state = self::STATE;
        $state['sources'] = [];
        $result = BriefingSynthesis::compose($state, [self::PATH => self::CONFIRMED]);

        self::assertSame([], $result['partials']);
        $effective = $result['proposal'][self::PATH];
        self::assertSame('pending', $effective['status']);
        self::assertStringNotContainsString(self::PROGRESS['finding'], $effective['question']);
        self::assertValidDecision($effective);
    }

    public function test_preserva_as_citacoes_distintas_sem_duplicar_achado_ja_incluido_na_pergunta(): void
    {
        $state = self::STATE;
        $state['history'][] = ['role' => 'client', 'text' => 'Inclusive no depósito.'];
        $state['sources'][self::PATH][] = ['turn' => 1, 'quote' => self::QUOTE];
        $state['sources'][self::PATH][] = ['turn' => 2, 'quote' => 'por um dia'];
        $state['sources'][self::PATH][] = ['turn' => 3, 'quote' => 'no depósito'];
        $question = self::PROGRESS['finding'].' '.self::PENDING['question'];
        $result = BriefingSynthesis::compose($state, [self::PATH => ['status' => 'pending', 'question' => $question]]);

        $effective = $result['proposal'][self::PATH];
        self::assertSame($question, $effective['question']);
        self::assertSame(1, substr_count($effective['source'], self::QUOTE));
        self::assertStringContainsString('no depósito', $effective['source']);
        self::assertStringNotContainsString('por um dia', $effective['source']);
        self::assertValidDecision($effective);
    }

    public function test_topico_ainda_nao_abordado_nao_gera_proposta(): void
    {
        $state = self::STATE;
        $state['progress'] = $state['sources'] = [];
        $state['cards'][self::PATH]['question'] = 'Quais são os requisitos de qualidade?';
        $result = BriefingSynthesis::compose($state, []);

        self::assertSame([self::PATH], $result['pending']);
        self::assertSame([], $result['proposal']);
        self::assertSame([], $result['partials']);
    }

    public function test_observacao_sem_achado_nao_aceita_confirmacao_da_sintese(): void
    {
        $state = self::STATE;
        $state['cards'][self::REUSE] = ['requirement' => 'preferred', 'question' => 'O que será reaproveitado?'];
        $raw = [self::REUSE => ['status' => 'confirmed', 'value' => 'Reutilizar o catálogo.', 'source' => 'consulta ao catálogo']];
        $result = BriefingSynthesis::compose($state, $raw);

        self::assertSame($raw, $result['rawProposal']);
        self::assertArrayNotHasKey(self::REUSE, $result['proposal']);
        self::assertArrayNotHasKey(self::REUSE, $result['partials']);
        self::assertSame([self::PATH], $result['pending']);
    }

    #[TestWith(['open', null])]
    #[TestWith(['deferred', ['status' => 'pending', 'question' => 'A licença permite a redistribuição?']])]
    #[TestWith(['open', ['status' => 'confirmed', 'value' => 'A licença permite reutilizar.', 'source' => 'Temos uma biblioteca']])]
    public function test_observacao_parcial_conserva_a_pendencia_sem_obrigar_a_entrevista(string $status, ?array $decision): void
    {
        $state = self::STATE;
        $state['cards'][self::REUSE] = ['requirement' => 'preferred', 'question' => 'O que será reaproveitado?'];
        $quote = 'Temos uma biblioteca de consulta';
        $state['history'][] = ['role' => 'client', 'text' => $quote.', mas precisamos conferir a licença.'];
        $state['sources'][self::REUSE] = [['turn' => 3, 'quote' => $quote]];
        $state['progress'][self::REUSE] = [
            'status' => $status, 'finding' => 'Já existe uma biblioteca de consulta.',
            'gap' => 'A licença autoriza o uso no aplicativo?', 'impact' => 'Pode impedir a reutilização.',
        ];
        $raw = $decision === null ? [] : [self::REUSE => $decision];
        $result = BriefingSynthesis::compose($state, $raw);

        self::assertSame($raw, $result['rawProposal']);
        self::assertSame([self::PATH], $result['pending']);
        self::assertArrayHasKey(self::REUSE, $result['partials']);
        self::assertSame($status, $result['partials'][self::REUSE]['status']);
        self::assertArrayHasKey(self::REUSE, $result['proposal']);
        $effective = $result['proposal'][self::REUSE];
        self::assertSame('pending', $effective['status']);
        self::assertStringContainsString($state['progress'][self::REUSE]['finding'], $effective['question']);
        self::assertStringContainsString($decision['question'] ?? $state['progress'][self::REUSE]['gap'], $effective['question']);
        self::assertStringContainsString($quote, $effective['source']);
        self::assertValidDecision($effective);
    }

    #[TestWith([self::CONFIRMED])]
    #[TestWith([self::PENDING])]
    #[TestWith([null])]
    public function test_topico_resolvido_usa_a_sintese_confirmada_ou_a_decisao_registrada(?array $decision): void
    {
        $state = self::STATE;
        $state['progress'][self::PATH] = ['status' => 'resolved', 'finding' => self::PROGRESS['finding']];
        $change = ['value' => self::PROGRESS['finding']] + self::CONFIRMED;
        $state['result']['pending'] = [];
        $state['result']['changes'] = [self::PATH => $change];
        $raw = $decision === null ? [] : [self::PATH => $decision];
        $result = BriefingSynthesis::compose($state, $raw);

        self::assertSame($raw, $result['rawProposal']);
        self::assertSame([], $result['partials']);
        $effective = $result['proposal'][self::PATH];
        self::assertSame($decision === self::CONFIRMED ? self::CONFIRMED : $change, $effective);
        self::assertValidDecision($effective);
    }

    public function test_dispensa_nao_vira_confirmacao(): void
    {
        $state = self::STATE;
        $reason = 'O cliente dispensou este requisito.';
        $state['progress'][self::PATH] = ['status' => 'exempt', 'finding' => $reason];
        $state['result']['pending'] = [];
        $state['result']['exempt'][self::PATH] = $reason;
        $result = BriefingSynthesis::compose($state, [self::PATH => self::CONFIRMED]);

        self::assertSame($reason, $result['exempt'][self::PATH]);
        self::assertNotSame('confirmed', $result['proposal'][self::PATH]['status'] ?? null);
        self::assertSame([], $result['partials']);
    }

    private static function assertValidDecision(array $decision): void
    {
        self::assertContains($decision['status'], ['confirmed', 'pending']);
        $field = $decision['status'] === 'confirmed' ? 'value' : 'question';
        self::assertNotEmpty(trim($decision[$field]));
    }
}
