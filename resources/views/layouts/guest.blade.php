<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">

        <title>{{ config('app.name', 'Job2You') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=Instrument+Sans:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="antialiased">
        <a href="#main-content" class="skip-link">Aller au contenu</a>

        <div class="auth-page">
            <main class="auth-shell" id="main-content" style="display: block; max-width: 28rem;">
                <div class="auth-form-side">
                    <div class="auth-form-inner">
                        <a href="{{ url('/') }}" class="auth-back-home">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i>Retour à l'accueil
                        </a>

                        <a href="/" class="d-inline-block mb-4" aria-label="Job2You, accueil">
                            <x-application-logo class="job2you-logo" />
                        </a>

                        <div class="app-card">
                            <div class="app-card-body">
                                {{ $slot }}
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </body>
</html>
