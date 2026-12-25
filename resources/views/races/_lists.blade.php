{{-- Upcoming races, then past ones. $upcoming, $past --}}
<section id="races" class="bg-[#0d0d0d] py-24 scroll-mt-16">
    <div class="mx-auto px-8" style="max-width:1280px;">
        @if($upcoming->isEmpty())
        @php($social = 'py-3 px-6 text-sm font-bold rounded-lg border border-white/40 text-white hover:border-white transition-colors')
        <div data-reveal class="relative rounded-2xl border border-white/10 overflow-hidden bg-gradient-to-br from-[#274B35] to-[#0d1a13] px-6 py-16 md:py-20 text-center">
            <div class="absolute inset-0 opacity-10" style="background-image:url('/images/pattern-1.svg'); background-size:auto 95px;"></div>
            <div class="relative">
                <h2 class="text-3xl md:text-4xl font-bold text-white">Our next race is on the way</h2>
                <p class="text-gray-200 text-lg mt-4">Follow us to hear when registration opens.</p>
                <div class="flex flex-wrap justify-center gap-3 mt-8">
                    <a href="https://www.facebook.com/profile.php?id=61585439769463" target="_blank" rel="noopener noreferrer" class="{{ $social }}">Facebook</a>
                    <a href="https://www.instagram.com/ricon.race/" target="_blank" rel="noopener noreferrer" class="{{ $social }}">Instagram</a>
                </div>
            </div>
        </div>
        @else
        <h2 class="text-3xl md:text-4xl font-bold text-white mb-10">Upcoming Races</h2>
        <ul class="grid md:grid-cols-2 gap-8">
            @each('races._card', $upcoming, 'race')
        </ul>
        @endif
    </div>
</section>

@if($past->isNotEmpty())
<section id="past-races" class="bg-[#111111] py-24 scroll-mt-16">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h2 class="text-3xl md:text-4xl font-bold text-white mb-10">Past Races</h2>
        <ul class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($past as $race)
            <li data-reveal>
                <a href="{{ $race->publicUrl() }}" class="block h-full rounded-2xl border border-white/10 bg-[#161616] overflow-hidden hover:border-white/40 transition-colors">
                    @include('races._banner', ['class' => 'h-36'])
                    <span class="block p-6">
                        <span class="block text-lg font-bold text-white break-words">{{ $race->name }}</span>
                        <span class="block text-gray-400 mt-1">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</span>
                    </span>
                </a>
            </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
