<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name') }}</title>
        <link rel="icon" href="{{ asset('media/app/logo.svg') }}" type="image/svg+xml">
        <link rel="alternate icon" href="{{ asset('media/app/logo.ico') }}">
        @routes
        @viteReactRefresh
        @vite('resources/js/App.tsx')
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
