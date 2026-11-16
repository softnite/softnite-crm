<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#f23e31">

        {{-- The agent app can be installed on the phone (PWA) --}}
        <link rel="manifest" href="/manifest.webmanifest">
        {{-- The Admin's own logo (set by the Master Admin) in the browser tab, else Softnite's --}}
        <link rel="icon" href="{{ $page['props']['brandLogo'] ?? '/brand/softnite-favicon.png' }}">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        {{-- Rubik, like softnite.in; Noto Sans covers the Indian scripts --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;500;600&family=Noto+Sans:wght@400;500&display=swap" rel="stylesheet">

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Softnite CRM') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
