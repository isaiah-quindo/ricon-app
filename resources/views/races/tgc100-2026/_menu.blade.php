{{-- Links between the TGC 100 2026 pages. Goes right after the hero. --}}
@php
$menu = [
    'index' => 'Overview', '100km' => '100K', '60km' => '60K', '21km' => '21K', '10km' => '10K',
    'rules' => 'Rules', 'faqs' => 'FAQs', 'handbook' => 'Handbook',
];
// A route map belongs to its distance.
$current = request()->routeIs('tgc100-2026.route') ? request()->route('slug') : Str::after(request()->route()?->getName() ?? '', 'tgc100-2026.');
@endphp
<nav class="bg-black border-b border-white/10" aria-label="TGC 100 2026">
    <div class="mx-auto px-8 overflow-x-auto" style="max-width:1280px;">
        <div class="flex items-center gap-6 h-14 text-sm whitespace-nowrap">
            <span class="font-bold text-white">TGC 100 2026</span>
            @foreach($menu as $page => $label)
            <a href="{{ route("tgc100-2026.{$page}") }}" @if($current === $page) aria-current="page" @endif
                class="transition-colors {{ $current === $page ? 'text-orange-400 font-semibold' : 'text-gray-300 hover:text-white' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</nav>
