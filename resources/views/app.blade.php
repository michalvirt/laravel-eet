<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="csp-nonce" content="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    <title>{{ config('app.name', 'Pokladna') }}</title>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @inertiaHead
</head>
<body>
    <script data-page="app" type="application/json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($page, JSON_HEX_TAG) !!}</script>
    <div id="app"></div>
</body>
</html>
