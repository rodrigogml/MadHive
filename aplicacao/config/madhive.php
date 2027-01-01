<?php

return [
    'git' => [
        'executable' => env('MH_GIT_EXECUTABLE'),
        'hooks' => (bool) env('MH_GIT_HOOKS', false),
        'diff' => env('MH_GIT_DIFF'),
        'lfs_bytes' => (int) env('MH_GIT_LFS_BYTES', 512 * 1024 * 1024),
        'svn_mirrors' => env('MH_GIT_SVN_MIRRORS'),
        'hosts' => array_map('trim', explode(',', (string) env('MH_GIT_HOSTS', 'github.com,gitlab.com,bitbucket.org'))),
        // Somente o caminho da pasta administrativa vai para o cache de configuração.
        'profiles' => env('MH_GIT_PROFILES'),
    ],
    'transport' => env('MH_TRANSPORT', 'simulated'),
    'workspace' => dirname(base_path()).DIRECTORY_SEPARATOR.'Work',
    // Executáveis compartilhados de confiança do servidor, na sintaxe do PATH.
    'codex_executables' => explode(PATH_SEPARATOR, (string) env('MH_CODEX_EXECUTABLES', '')),

    // Limites de leitura por arquivo, em bytes, independentes do Chat e do download.
    'preview' => [
        'text' => (int) env('MH_PREVIEW_TEXT_BYTES', 2 * 1024 * 1024),
        'markdown' => (int) env('MH_PREVIEW_MARKDOWN_BYTES', 1024 * 1024),
        'pdf' => (int) env('MH_PREVIEW_PDF_BYTES', 50 * 1024 * 1024),
        'image' => (int) env('MH_PREVIEW_IMAGE_BYTES', 5 * 1024 * 1024),
        'font' => (int) env('MH_PREVIEW_FONT_BYTES', 5 * 1024 * 1024),
        'media' => (int) env('MH_PREVIEW_MEDIA_BYTES', 50 * 1024 * 1024),
    ],

    // Arquivos exclusivos do piloto de conversas da calculadora.
    'briefing' => base_path('../mh-docs/discovery/exemplo-calculadora.json'),
    'calculator_workspace' => storage_path('app/private/calculadora'),
];
