{{-- Admin menu. Always shown on wide screens, a drawer below that. `open` comes from layouts/admin. --}}
@php
$onQuiz = request()->routeIs('admin.training-signups.*') && request('tab') === 'quiz';

// Heading => [label, link, icon, is this the current page]
$sections = [
    '' => [
        ['Dashboard', route('admin.dashboard'), 'home', request()->routeIs('admin.dashboard')],
    ],
    'Events' => [
        ['Races', route('admin.races.index'), 'flag', request()->routeIs('admin.races.*', 'admin.race-categories.*', 'admin.registrations.*', 'admin.registration-groups.*')],
        ['Discount Codes', route('admin.discount-codes.index'), 'tag', request()->routeIs('admin.discount-codes.*')],
        // Hidden for now. The pages still work at /admin/live.
        // ['Live Tracking', route('admin.live.index'), 'map-pin', request()->routeIs('admin.live.*')],
    ],
    'Shop' => [
        ['Orders', route('admin.orders.index'), 'shopping-bag', request()->routeIs('admin.orders.*')],
        ['Inventory', route('admin.products.index'), 'cube', request()->routeIs('admin.products.*')],
    ],
    'Volunteers' => [
        ['All Volunteers', route('admin.volunteers.index'), 'user-group', request()->routeIs('admin.volunteers.*')],
        ['Applications', route('admin.volunteer-applications.index'), 'hand-raised', request()->routeIs('admin.volunteer-applications.*')],
        ['Rewards', route('admin.volunteer-rewards.index'), 'gift', request()->routeIs('admin.volunteer-rewards.*')],
        // Hidden: the paid membership was replaced by free volunteering. The old records are still at /admin/volunteer-memberships.
        // ['Volunteer Memberships', route('admin.volunteer-memberships.index'), 'identification', request()->routeIs('admin.volunteer-memberships.*')],
    ],
    'Programs' => [
        ['Training Program', route('admin.training-signups.index'), 'calendar-days', request()->routeIs('admin.training-signups.*') && ! $onQuiz],
        ['21K Quiz', route('admin.training-signups.index', ['tab' => 'quiz']), 'question-mark-circle', $onQuiz],
        ['Grant Applications', route('admin.grant-applications.index'), 'academic-cap', request()->routeIs('admin.grant-applications.*')],
    ],
];
@endphp

{{-- Starts closed so it doesn't flash on load. `invisible` keeps a closed drawer out of the tab order. --}}
<aside id="admin-sidebar"
    class="fixed inset-y-0 left-0 z-50 w-64 flex flex-col bg-gray-900 transition-all duration-200 invisible -translate-x-full lg:visible lg:translate-x-0"
    :class="{ 'invisible -translate-x-full': ! open }">

    <div class="flex items-center justify-between h-16 px-6 flex-shrink-0">
        <a href="{{ route('admin.dashboard') }}"><img src="/ricon-logo.svg" alt="Ricon"></a>
        <button type="button" @click="open = false" x-ref="close" class="lg:hidden -mr-2 p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-800 transition-colors" aria-label="Close menu">
            <x-heroicon-o-x-mark class="w-6 h-6" />
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-2" aria-label="Admin" x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' })">
        @foreach($sections as $heading => $links)
        @if($heading)
        <p class="px-3 mt-5 mb-1 text-xs font-semibold text-gray-400">{{ $heading }}</p>
        @endif
        <ul class="space-y-0.5">
            @foreach($links as [$label, $url, $icon, $current])
            <li>
                <a href="{{ $url }}" @if($current) aria-current="page" @endif
                    class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-colors {{ $current ? 'bg-gray-800 text-white' : 'text-gray-300 hover:text-white hover:bg-gray-800' }}">
                    <x-dynamic-component :component="'heroicon-o-' . $icon" class="w-5 h-5 flex-shrink-0 {{ $current ? 'text-orange-500' : 'text-gray-400' }}" />
                    {{ $label }}
                </a>
            </li>
            @endforeach
        </ul>
        @endforeach
    </nav>

    <div class="flex items-center justify-between gap-3 px-6 py-4 border-t border-gray-800 flex-shrink-0">
        <span class="text-sm text-gray-300 truncate">{{ Auth::user()->name }}</span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="-mr-3 px-3 py-2 text-sm font-medium text-gray-300 hover:text-white hover:bg-gray-800 rounded-lg transition-colors">Logout</button>
        </form>
    </div>
</aside>
