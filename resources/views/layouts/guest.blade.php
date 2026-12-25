<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <link rel="icon" type="image/svg+xml" href="/logomark.svg">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $heading }} | {{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Kufam:ital,wght@0,400..900;1,400..900&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <main class="min-h-screen flex flex-col sm:justify-center items-center px-4 py-10 bg-gray-50">
            <a href="/"><img src="/ricon-logo-dark.svg" alt="Ricon" class="h-10 w-auto"></a>

            <div class="w-full max-w-md mt-8 p-6 sm:p-8 bg-white border border-gray-200 rounded-2xl shadow-sm">
                <h1 class="text-2xl font-bold text-gray-900 mb-6">{{ $heading }}</h1>
                {{ $slot }}
            </div>
        </main>

        {{-- Shows that a form is being sent, and stops a second click from sending it twice. --}}
        <script>
            document.addEventListener('submit', (event) => {
                const button = event.target.querySelector('button[type="submit"]');
                if (! button || event.defaultPrevented) return;
                button.style.minWidth = button.offsetWidth + 'px';
                button.dataset.label = button.innerHTML;
                button.textContent = 'Please wait...';
                button.disabled = true;
            });
            // The Back button can bring this page back exactly as it was left.
            window.addEventListener('pageshow', () => document.querySelectorAll('button[data-label]').forEach((button) => {
                button.innerHTML = button.dataset.label;
                button.disabled = false;
                delete button.dataset.label;
            }));
        </script>
    </body>
</html>
