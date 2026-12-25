@props(['label', 'value', 'note', 'icon', 'color' => 'text-indigo-600 bg-indigo-50', 'href' => null])

{{-- One number on an admin page. Links to the matching list when `href` is given. --}}
<{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif
    class="block bg-white rounded-xl border border-gray-200 p-5 {{ $href ? 'hover:border-gray-300 transition-colors' : '' }}">
    <div class="flex items-center justify-between gap-2 mb-3">
        <span class="text-sm font-medium text-gray-600">{{ $label }}</span>
        <span class="w-9 h-9 flex-shrink-0 rounded-lg flex items-center justify-center {{ $color }}">
            <x-dynamic-component :component="'heroicon-o-' . $icon" class="w-5 h-5" />
        </span>
    </div>
    <p class="text-xl sm:text-3xl font-bold text-gray-900 break-words">{{ $value }}</p>
    <p class="text-xs text-gray-500 mt-1">{{ $note }}</p>
</{{ $href ? 'a' : 'div' }}>
