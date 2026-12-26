<?php

return [
    'transport' => env('MH_TRANSPORT', 'simulated'),
    'workspace' => dirname(base_path()).DIRECTORY_SEPARATOR.'Work',
    // Executáveis compartilhados de confiança do servidor, na sintaxe do PATH.
    'codex_executables' => explode(PATH_SEPARATOR, (string) env('MH_CODEX_EXECUTABLES', '')),

    // Arquivos exclusivos do piloto de conversas da calculadora.
    'briefing' => base_path('../mh-docs/discovery/exemplo-calculadora.json'),
    'calculator_workspace' => storage_path('app/private/calculadora'),
];
