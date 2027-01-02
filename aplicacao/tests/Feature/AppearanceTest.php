<?php

declare(strict_types=1);

namespace Tests\Feature;

use Dom\HTMLDocument;

final class AppearanceTest extends AuthenticatedWorkspaceTestCase
{
    public function test_cor_da_barra_e_a_mesma_no_manifesto_na_aplicacao_e_na_pagina_offline(): void
    {
        $this->withoutVite();
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('#111317', $manifest['theme_color']);

        $workspace = $this->get('/')->assertOk()->getContent();
        $offline = file_get_contents(public_path('pwa/offline.html'));
        foreach ([$workspace, $offline] as $html) {
            $page = HTMLDocument::createFromString($html);
            $meta = $page->querySelector('meta[name="theme-color"]');
            self::assertSame($manifest['theme_color'], $meta?->getAttribute('content'));
        }
    }

    public function test_recursos_da_aparencia_sao_versionados_pelo_conteudo(): void
    {
        $this->withoutVite();
        $response = $this->get('/')->assertOk();

        foreach (['tokens.css', 'themes.css', 'appearance.js'] as $file) {
            $path = 'design-system/'.$file;
            $version = hash_file('xxh3', public_path($path));
            $response->assertSee('/'.$path.'?v='.$version, false);
        }
    }
}
