{{-- Signed in runners and volunteers. No public links, and no Meta Pixel: these pages are private. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/svg+xml" href="/logomark.svg">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | RiCON</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Kufam:wght@400..900&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen flex flex-col bg-gray-50 text-gray-900 font-sans antialiased">
    <header class="bg-white border-b border-gray-200">
        <div class="mx-auto px-6 sm:px-8 h-16 flex items-center justify-between gap-4" style="max-width:1120px;">
            <a href="{{ route('dashboard') }}" aria-label="My dashboard"><img src="/ricon-logo-dark.svg" alt="RiCON"></a>

            @include('layouts._account_menu')
        </div>
    </header>

    <main class="flex-1 pt-8 md:pt-12 pb-16">@yield('content')</main>

    <footer class="mx-auto w-full px-6 sm:px-8 pb-8 text-gray-600" style="max-width:1120px;">
        <p class="border-t border-gray-200 pt-6">Need help? Email <a href="mailto:partnership@ricon.ph" class="text-orange-700 font-semibold hover:underline">partnership@ricon.ph</a>.</p>
    </footer>

    <x-confirm-dialog />
    @stack('scripts')
</body>

</html>
