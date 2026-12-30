<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ config('workspace.name') }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <meta name="theme-color" content="#4f46e5">
    <script>
        // Set the theme before the page paints, so dark mode never flashes white.
        (function () {
            var saved = localStorage.getItem('easyit-dark');
            var dark = saved === null ? window.matchMedia('(prefers-color-scheme: dark)').matches : saved === '1';
            document.documentElement.classList.toggle('dark', dark);
            try {
                document.documentElement.dataset.font = localStorage.getItem('easyit-font') || 'md';
                document.documentElement.classList.toggle('contrast', localStorage.getItem('easyit-contrast') === '1');
            } catch (e) {}
        })();
    </script>
    @routes
    @vite(['resources/css/app.css', 'resources/scss/app.scss', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="h-full antialiased">
    @inertia
    <script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js');</script>
</body>
</html>
