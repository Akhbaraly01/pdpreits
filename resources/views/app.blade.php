<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="APM Realtime Election Intelligence Tracking System — verified polling-unit reporting, agent networks, and open collation methodology for Nigeria.">
        <meta name="theme-color" content="#0b7a3b">
        <link rel="icon" type="image/svg+xml" href="/apm-reits.svg">
        <link rel="apple-touch-icon" href="/apm-reits.svg">
        <title inertia>{{ config('app.name', 'APM Realtime Election Intelligence Tracking System') }}</title>
        <script nonce="{{ Vite::cspNonce() }}">
            (function () {
                try {
                    var stored = localStorage.getItem('theme');
                    var dark = stored === 'dark' || (!stored && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {}
            })();
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    </head>
    <body class="min-h-full bg-background font-sans text-foreground antialiased">
        @inertia
    </body>
</html>
