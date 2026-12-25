{{-- One line in a list of races to join. $race, $url, $action (button text), $note (optional) --}}
<li class="flex flex-wrap sm:flex-nowrap items-center gap-x-5 gap-y-4 p-4 md:p-5">
    {{-- Race logos are made for dark backgrounds. --}}
    <span class="relative flex-none w-24 h-16 rounded-lg overflow-hidden bg-gray-900 flex items-center justify-center p-3">
        <img src="{{ $race->logo_url ?? '/ricon-logo.svg' }}" alt="" loading="lazy" class="max-w-full max-h-full object-contain">
    </span>
    <div class="flex-1 min-w-40">
        <h3 class="text-gray-900 font-bold text-lg leading-snug break-words">{{ $race->name }}</h3>
        <p class="text-gray-600">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
        @isset($note)<p class="text-gray-600">{{ $note }}</p>@endisset
    </div>
    <a href="{{ $url }}" aria-label="{{ $action }}: {{ $race->name }}" class="w-full sm:w-auto text-center py-2.5 px-5 font-bold rounded-lg border border-orange-600 text-orange-700 hover:bg-orange-600 hover:text-white transition-colors">{{ $action }}</a>
</li>
