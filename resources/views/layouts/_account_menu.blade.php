{{-- The photo or initials that open the menu of whoever is logged in. $onSite (optional): true on the public site. --}}
@php
$me = auth()->user();
$onSite ??= false;
$menuLink = 'flex items-center gap-3 px-4 py-2.5 text-gray-700 hover:bg-gray-50 hover:text-gray-900 transition-colors';
@endphp
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button type="button" @click="open = ! open" :aria-expanded="open" aria-label="My menu"
        class="flex items-center gap-2 p-1 pr-2 rounded-full hover:bg-gray-500/20 transition-colors">
        <x-avatar :user="$me" class="w-9 h-9 text-sm" />
        <x-heroicon-o-chevron-down class="stroke-2 w-4 h-4 text-gray-500" />
    </button>
    <div x-show="open" x-transition.opacity.duration.100ms style="display: none;"
        class="absolute {{ $onSite ? '-right-12 lg:right-0' : 'right-0' }} z-40 mt-2 w-64 rounded-xl border border-gray-200 bg-white shadow-xl overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-200">
            <p class="font-semibold text-gray-900 break-words">{{ $me->name }}</p>
            <p class="text-sm text-gray-600 [overflow-wrap:anywhere]">{{ $me->email }}</p>
        </div>
        <div class="py-1">
            @if($me->role === 'admin')<a href="{{ route('admin.dashboard') }}" class="{{ $menuLink }}"><x-heroicon-o-cog-6-tooth class="w-5 h-5" /> Admin</a>@endif
            <a href="{{ route('dashboard') }}" class="{{ $menuLink }}"><x-heroicon-o-home class="w-5 h-5" /> My dashboard</a>
            <a href="{{ route('account.edit') }}" class="{{ $menuLink }}"><x-heroicon-o-user-circle class="w-5 h-5" /> My account</a>
            @unless($onSite)<a href="/" class="{{ $menuLink }}"><x-heroicon-o-globe-alt class="w-5 h-5" /> RiCON website</a>@endunless
        </div>
        <form method="POST" action="{{ route('logout') }}" class="py-1 border-t border-gray-200">
            @csrf
            <button type="submit" class="w-full {{ $menuLink }}"><x-heroicon-o-arrow-right-on-rectangle class="w-5 h-5" /> Log out</button>
        </form>
    </div>
</div>
