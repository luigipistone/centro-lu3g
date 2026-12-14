<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-event-theme="{{ app(\App\Services\EventThemeService::class)->forUser(auth()->id()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Il Centro') }}</title>
        <meta name="theme-color" content="#0b6ef3">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/brand/logo-gestionale-webapp.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        <script>
            window.CentroPush = {
                vapidPublicKey: @json(config('services.webpush.public_key')),
            };
        </script>
        @vite('resources/js/app.js')
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
        @include('partials.theme-favicon')
    </body>
</html>
