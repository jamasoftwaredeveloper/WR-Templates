<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('img/logo.png') }}">
    @vite('resources/css/app.css')
    @livewireStyles
</head>
<body class="grid min-h-dvh place-items-center bg-surface p-4 sm:p-6">
    {{ $slot }}
    @livewireScripts
</body>
</html>
