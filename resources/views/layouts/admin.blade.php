<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/svg+xml" href="/logomark.svg">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') — {{ config('app.name', 'Ricon') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>

<body class="font-sans antialiased bg-gray-50">

    <div x-data="{ open: false }" @keydown.escape.window="open = false">
        @include('layouts._admin_sidebar')

        {{-- Dims the page behind the open drawer --}}
        <div x-show="open" x-cloak x-transition.opacity @click="open = false" class="lg:hidden fixed inset-0 z-40 bg-black/50"></div>

        <header class="lg:hidden flex items-center justify-between h-16 px-6 bg-gray-900">
            <a href="{{ route('admin.dashboard') }}"><img src="/ricon-logo.svg" alt="Ricon"></a>
            <button type="button" @click="open = true; setTimeout(() => $refs.close.focus(), 50)"
                class="-mr-2 p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-800 transition-colors"
                aria-label="Open menu" aria-controls="admin-sidebar" :aria-expanded="open.toString()">
                <x-heroicon-o-bars-3 class="w-6 h-6" />
            </button>
        </header>
    </div>

    <!-- Flash messages -->
    @if(session('success') || session('error'))
    <div class="fixed top-4 right-4 left-4 sm:left-auto sm:w-full sm:max-w-sm z-[60] flex flex-col gap-3 pointer-events-none" role="status" aria-live="polite">
        @if(session('success'))
        <div x-data="{ show: false }" x-init="$nextTick(() => show = true); setTimeout(() => show = false, 6000)" x-show="show"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-x-4"
            x-transition:enter-end="opacity-100 translate-x-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="pointer-events-auto flex items-start gap-3 p-4 bg-green-50 border border-green-200 rounded-xl text-sm text-green-800 shadow-lg">
            <svg class="w-5 h-5 text-green-500 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
            </svg>
            <span>{{ session('success') }}</span>
            <button @click="show = false" class="ml-auto text-green-500 hover:text-green-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        @endif
        @if(session('error'))
        <div x-data="{ show: false }" x-init="$nextTick(() => show = true)" x-show="show"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-x-4"
            x-transition:enter-end="opacity-100 translate-x-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="pointer-events-auto flex items-start gap-3 p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-800 shadow-lg">
            <svg class="w-5 h-5 text-red-500 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
            </svg>
            <span>{{ session('error') }}</span>
            <button @click="show = false" class="ml-auto text-red-500 hover:text-red-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        @endif
    </div>
    @endif

    <!-- Page content -->
    <main class="lg:pl-64">
        <div class="max-w-[1280px] mx-auto p-6">
            @yield('content')
        </div>
    </main>

    <x-confirm-dialog />

    @stack('scripts')

</body>

</html>