<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Project\Service\ProjectMarkdownRenderer;
use PHPUnit\Framework\TestCase;

final class ProjectMarkdownRendererTest extends TestCase
{
    public function test_mapa_de_linhas_segue_o_gfm_em_titulos_repetidos_e_setext_com_quebras_mistas(): void
    {
        $html = new ProjectMarkdownRenderer('')->convert("# Projeto\r\n\r\nProjeto\n=======\n\n```\n# Exemplo\n```");
        self::assertSame(2, substr_count($html, 'data-source-line'));
        self::assertStringContainsString('data-document-heading="projeto" data-source-line="1" data-source-end="1"', $html);
        self::assertStringContainsString('data-document-heading="projeto-1" data-source-line="3" data-source-end="4"', $html);
    }

    public function test_titulos_aceitam_acentos_formatacao_e_repeticoes_sem_colidir_entre_documentos(): void
    {
        $renderer = new ProjectMarkdownRenderer('');
        $html = $renderer->convert(<<<'MD'
            # Visão **Geral** do `APP`!
            ## Visão Geral do APP-1
            ### Visão Geral do APP

            [Ir para a seção](#visão-geral-do-app)
            MD);
        self::assertStringContainsString('data-document-heading="visão-geral-do-app"', $html);
        self::assertStringContainsString('data-document-heading="visão-geral-do-app-1"', $html);
        self::assertStringContainsString('data-document-heading="visão-geral-do-app-2"', $html);
        self::assertStringContainsString('data-document-link="#vis%C3%A3o-geral-do-app" href="#"', $html);
        self::assertStringContainsString('data-document-heading="visão-geral-do-app"', $renderer->convert('# Visão Geral do APP'));
    }

    public function test_gfm_interpreta_tabelas_tarefas_somente_leitura_e_texto_riscado(): void
    {
        $html = new ProjectMarkdownRenderer('')->convert(<<<'MD'
            | Tarefa | Situação |
            | --- | --- |
            | Revisar | ~~Pendente~~ |

            - [x] Ler
            - [ ] Revisar
            MD);
        self::assertStringContainsString('<table>', $html);
        self::assertStringContainsString('<del>Pendente</del>', $html);
        self::assertSame(2, substr_count($html, 'disabled=""'));
        self::assertSame(1, substr_count($html, 'checked=""'));
    }

    public function test_alertas_preservam_o_conteudo_e_as_citacoes_normais(): void
    {
        $renderer = new ProjectMarkdownRenderer('');
        foreach (['note' => 'Nota', 'tip' => 'Dica', 'important' => 'Importante', 'warning' => 'Aviso', 'caution' => 'Cuidado'] as $type => $title) {
            $html = $renderer->convert('> [!'.strtoupper($type)."]\n> **Atenção**\n>\n> Segunda parte");
            self::assertStringContainsString('class="markdown-alert markdown-alert-'.$type.'"', $html);
            self::assertStringContainsString('<p class="markdown-alert-title">'.$title.'</p>', $html);
            self::assertStringContainsString('<strong>Atenção</strong>', $html);
            self::assertStringContainsString('Segunda parte', $html);
        }
        $html = $renderer->convert("> [!TIP]\n>\n> Um conselho\n\n> [!EXEMPLO]\n> Citação\n\n> [!TIP]**texto**");
        self::assertStringContainsString('markdown-alert-tip', $html);
        self::assertStringContainsString('<p>Um conselho</p>', $html);
        self::assertSame(2, substr_count($html, '<blockquote>'));
        self::assertStringContainsString('[!EXEMPLO]', $html);
    }

    public function test_referencias_locais_preservam_a_url_relativa_mas_nao_disparam_requisicoes(): void
    {
        $html = new ProjectMarkdownRenderer('docs/produto')->convert(<<<'MD'
            [**Manual**](../guia%20de%20uso.md#início)
            [Termos](../.././termos.PDF)
            ![Logo **A** & "B"](./imagens/logo.png)
            MD);
        self::assertStringContainsString('data-document-link="../guia%20de%20uso.md#in%C3%ADcio" href="#">', $html);
        self::assertStringContainsString('<strong>Manual</strong>', $html);
        self::assertStringContainsString('data-document-link="../.././termos.PDF"', $html);
        self::assertStringContainsString('data-document-image="./imagens/logo.png" alt="Logo A &amp; &quot;B&quot;"', $html);
        self::assertStringNotContainsString(' src=', $html);
    }

    public function test_html_e_atributos_do_arquivo_ficam_visiveis_como_texto(): void
    {
        $html = new ProjectMarkdownRenderer('')->convert(<<<'MD'
            <iframe src="https://exemplo.invalid"></iframe>

            <img src="a" onerror="alert(1)">

            ![&lt;img&gt;](https://exemplo.invalid/logo.png)
            MD);
        self::assertStringContainsString('&lt;iframe', $html);
        self::assertStringContainsString('&lt;img&gt;', $html);
        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function test_recusa_esquemas_enderecos_absolutos_e_escapes_da_raiz_inclusive_codificados(): void
    {
        $renderer = new ProjectMarkdownRenderer('docs');
        foreach ([
            'https://exemplo.invalid', '//exemplo.invalid', 'javascript:alert(1)', 'data:image/png;base64,AAAA',
            'file:///a.txt', 'c:/a.txt', '/raiz', '%5C%5Crede', 'a%2Fb', 'a%00b', 'a%FFb', 'a?x=b',
            '../../externo', '%2e%2e/%2E%2E/externo', '#a%00b', '', '.', '..',
        ] as $reference) {
            $html = $renderer->convert("[Destino]($reference) ![Arte]($reference)");
            self::assertSame('<p>Destino Arte</p>', trim($html), $reference);
        }
        self::assertSame('<p>Arte</p>', trim($renderer->convert('![Arte](a.png#seção)')));
    }
}
