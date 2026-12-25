{{-- The logged in account: initial, name and email. --}}
<div class="flex items-center gap-4 rounded-xl bg-gray-50 border border-gray-200/60 p-4 {{ $class ?? '' }}">
    <span class="flex-none w-11 h-11 rounded-full bg-orange-600 text-white font-bold text-lg flex items-center justify-center" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
    <div class="min-w-0 flex-1 text-left">
        <p class="text-gray-900 font-semibold truncate">{{ auth()->user()->name }}</p>
        <p class="text-gray-600 text-sm truncate">{{ auth()->user()->email }}</p>
    </div>
</div>
