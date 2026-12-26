<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>MadHive</title>
    @include('partials.pwa-head')
    <style>
        .workspace-launch {
            min-height: 100dvh;
            position: relative;
            display: grid;
            place-content: center;
            justify-items: center;
            color: var(--text);
            font: var(--font-size-md)/1.5 var(--sans);
        }
        .workspace-launch img {
            position: absolute;
            bottom: calc(50% + var(--space-8));
            width: min(calc(240 * var(--size-unit)), 75vw);
            height: auto;
        }
    </style>
    @vite('resources/js/app.ts')
</head>
<body>
    <form id="logout" method="post" action="{{ route('logout') }}" hidden>@csrf</form>
    <div id="app">
        <div class="workspace-launch" role="status">
            <img src="/pwa/launch-seal.png" width="240" height="60" alt="">
            <span class="loading-line">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M21 12a9 9 0 1 1-6.22-8.56"/>
                </svg>
                Abrindo o MadHive…
            </span>
            <noscript>Ative o JavaScript para abrir o MadHive.</noscript>
        </div>
    </div>
</body>
</html>
