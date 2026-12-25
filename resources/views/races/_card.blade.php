{{-- One upcoming race. $race with its active raceCategories --}}
@php
$distances = $race->raceCategories->sortByDesc(fn ($category) => (float) $category->distance_km)->pluck('distance_km')->unique();
@endphp
<li data-reveal class="flex flex-col rounded-2xl border border-white/10 bg-[#161616] overflow-hidden">
    @include('races._banner', ['class' => 'h-52'])
    <div class="flex-1 flex flex-col p-6 md:p-8">
        @if($race->countdownLabel())<p class="text-orange-500 text-sm font-semibold mb-2">{{ $race->countdownLabel() }}</p>@endif
        <h3 class="text-2xl font-bold text-white break-words">{{ $race->name }}</h3>
        <p class="text-gray-300 mt-2">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
        @if($distances->isNotEmpty())
        <ul class="flex flex-wrap gap-2 mt-5" aria-label="Distances">
            @foreach($distances as $distance)<li class="px-3 py-1 rounded-full border border-white/20 text-sm font-semibold text-gray-200">{{ $distance }} KM</li>@endforeach
        </ul>
        @endif
        <div class="flex flex-wrap gap-3 mt-auto pt-8">
            @if($race->isRegistrationOpen())
            <a href="{{ route('registration.create', $race) }}" aria-label="Register for {{ $race->name }}" class="py-3 px-6 text-sm font-bold rounded-lg border border-orange-600 bg-orange-600 text-white hover:bg-orange-700 transition-colors">Register</a>
            @endif
            <a href="{{ $race->publicUrl() }}" aria-label="View {{ $race->name }}" class="py-3 px-6 text-sm font-bold rounded-lg border border-white/30 text-white hover:border-white transition-colors">View Race</a>
        </div>
    </div>
</li>
