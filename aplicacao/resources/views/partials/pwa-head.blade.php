@php
    $designAsset = static function (string $name): string {
        $path = 'design-system/'.$name;

        return '/'.$path.'?v='.hash_file('xxh3', public_path($path));
    };
@endphp
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#111317">
<meta name="apple-mobile-web-app-status-bar-style" content="black">
<link rel="stylesheet" href="{{ $designAsset('tokens.css') }}">
<link rel="stylesheet" href="{{ $designAsset('themes.css') }}">
<script src="{{ $designAsset('appearance.js') }}"></script>
<link rel="icon" href="/madhive.svg" type="image/svg+xml">
<link rel="manifest" href="/manifest.webmanifest">
<script src="/pwa/register.js" defer></script>
