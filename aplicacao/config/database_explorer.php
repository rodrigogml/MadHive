<?php

return [
    // Lista da instalação, sem DSNs, intervalos de portas ou credenciais de aplicação.
    'targets' => array_map('trim', explode(',', (string) env('MADHIVE_DATABASE_TARGETS', '127.0.0.1:3306,127.0.0.1:3307'))),
    'store' => array_map('trim', explode(',', (string) env('MADHIVE_DATABASE_STORE_TARGETS', '127.0.0.1:3306,127.0.0.1:3307'))),
    'export' => array_map('trim', explode(',', (string) env('MADHIVE_DATABASE_EXPORT_TARGETS', '127.0.0.1:3306,127.0.0.1:3307'))),
    'ca' => env('MADHIVE_DATABASE_CA'),
];
