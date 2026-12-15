<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::isRtl() ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link id="app-fonts" rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Tajawal:wght@400;500;700&display=swap">
        @vite(['resources/js/app.ts'])
        {{-- The panel colour from the general settings (DashboardTheme): only #RRGGBB values. --}}
        <style id="app-theme">{!! $themeCss ?? '' !!}</style>
        <script>try{if(localStorage.getItem('theme')==='dark'&&location.pathname.includes('/admin'))document.documentElement.classList.add('dark')}catch(e){}</script>
        @inertiaHead
    </head>
    <body class="dark:bg-gray-900">
        @inertia
    </body>
</html>
