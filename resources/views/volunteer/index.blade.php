@extends('layouts.public')
@section('title', 'Volunteer')
@section('theme', 'light')
@section('og_title', 'Become a RiCON Volunteer')
@section('og_description', 'Work a shift at a RiCON race and get the crew shirt, a meal, partner discounts, and race credit or a free race kit for longer shifts.')

@php
$ctaUrl = $hasApplied ? route('volunteer.dashboard') : route('volunteer.apply');
$ctaLabel = $hasApplied ? 'My Application' : 'Apply to Volunteer';

$rewards = [
    ['hours' => '3 to 6 hours', 'headline' => 'Crew shirt', 'text' => 'The official RiCON volunteer shirt, a meal during the event, and sponsor discounts and vouchers.'],
    ['hours' => '6 to 9 hours', 'headline' => '₱1,500 race credit', 'text' => 'Everything above, plus a snack and credit toward a future RiCON event.'],
    ['hours' => '9 hours or more', 'headline' => 'Free race kit', 'text' => 'The shirt, meal, snack and discounts, plus a free race kit for a selected upcoming RiCON event.'],
];

$photos = [
    'course'  => ['file' => 'water-station', 'alt' => 'Volunteers running the Tailings Dam water station'],
    'ops'     => ['file' => 'kit-claiming', 'alt' => 'Volunteers handing out race kits at the claiming tent'],
    'medical' => ['file' => 'medic', 'alt' => 'A medic checking on a runner beside the ambulance'],
    'media'   => ['file' => 'finish-gong', 'alt' => 'A photographer and an emcee with a runner at the finish gong'],
    'finish'  => ['file' => 'medals', 'alt' => 'Volunteers laying out finisher medals'],
    'others'  => ['file' => 'aid-supplies', 'alt' => 'Two volunteers carrying crates of aid station supplies'],
];
@endphp

@section('content')

{{-- ========================================================
         HERO
    ======================================================== --}}
<section class="relative bg-white pt-16 lg:min-h-[720px] lg:flex lg:items-center">
    <div class="w-full mx-auto px-8 py-14 lg:py-20" style="max-width:1280px;">
        <div class="lg:w-1/2 lg:pr-16">
            <h1 class="text-5xl md:text-6xl xl:text-7xl font-black text-gray-900 leading-none mb-6">
                Become a RiCON <span class="text-orange-600">Volunteer</span>
            </h1>
            <p class="text-gray-600 text-xl max-w-xl mb-8 leading-relaxed">It takes a village to bring a runner to a finish line. Work a shift, wear the crew shirt, and earn your way to your own start line.</p>
            <div class="flex flex-wrap gap-4">
                <a href="{{ $ctaUrl }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">{{ $ctaLabel }}</a>
                <a href="#rewards" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg border border-gray-300 text-gray-900 hover:border-gray-900 transition-colors">See What You Get</a>
            </div>
        </div>
    </div>
    <img src="{{ asset('images/volunteer/finish-award.webp') }}" alt="A volunteer placing a medal on a finisher at the TGC100 finish line" fetchpriority="high"
        class="w-full aspect-[4/3] object-cover object-[75%_30%] lg:absolute lg:aspect-auto lg:right-0 lg:top-16 lg:bottom-0 lg:w-1/2 lg:h-[calc(100%-4rem)] lg:rounded-bl-[5rem]">
</section>

{{-- ========================================================
         WHAT YOU GET
    ======================================================== --}}
<section id="rewards" class="bg-white py-20 scroll-mt-16">
    <div class="mx-auto px-8 grid grid-cols-1 lg:grid-cols-[1fr_400px] gap-12 lg:gap-16 items-center" style="max-width:1280px;">
        <div>
            <h2 class="text-3xl md:text-5xl font-bold text-gray-900 mb-4">What you get</h2>
            <p class="text-gray-600 text-lg max-w-xl mb-8 leading-relaxed">Volunteering is free, and the longer your shift, the more you take home.</p>

            <ul class="border-t border-gray-200/60">
                @foreach($rewards as $reward)
                <li class="grid grid-cols-1 sm:grid-cols-[150px_1fr] gap-1 sm:gap-6 py-7 border-b border-gray-200/60">
                    <p class="text-orange-700 font-semibold text-lg sm:pt-1">{{ $reward['hours'] }}</p>
                    <div>
                        <h3 class="text-gray-900 font-bold text-2xl md:text-3xl mb-2">{{ $reward['headline'] }}</h3>
                        <p class="text-gray-600 text-lg leading-relaxed">{{ $reward['text'] }}</p>
                    </div>
                </li>
                @endforeach
            </ul>
            <p class="text-gray-500 text-base mt-5">Discounts, race credits and free race kits may vary by event and partner.</p>
        </div>

        <figure x-data="{ view: 'front' }">
            <div class="bg-gray-100 rounded-2xl overflow-hidden aspect-square">
                <img src="{{ asset('images/volunteer-shirt-front.png') }}" alt="RiCON crew shirt, front" x-show="view === 'front'" class="w-full h-full object-contain">
                <img src="{{ asset('images/volunteer-shirt-back.png') }}" alt="RiCON crew shirt, back" x-show="view === 'back'" x-cloak class="w-full h-full object-contain" loading="lazy">
            </div>
            <figcaption class="flex items-center justify-between gap-4 mt-4">
                <span class="text-gray-900 font-semibold">RiCON crew shirt</span>
                <span class="flex gap-1 bg-gray-100 rounded-full p-1">
                    @foreach(['front' => 'Front', 'back' => 'Back'] as $side => $label)
                    <button type="button" @click="view = '{{ $side }}'" :aria-pressed="view === '{{ $side }}'"
                        class="text-sm font-bold py-1.5 px-4 rounded-full transition-colors"
                        :class="view === '{{ $side }}' ? 'bg-orange-600 text-white' : 'text-gray-600 hover:text-gray-900'">{{ $label }}</button>
                    @endforeach
                </span>
            </figcaption>
        </figure>
    </div>
</section>

{{-- ========================================================
         ROLES
    ======================================================== --}}
@php
// A group with no roles left has nothing to show.
$areas = array_filter(config('volunteer.role_categories'), fn ($key) => $roles->contains('category', $key), ARRAY_FILTER_USE_KEY);
@endphp
<section id="roles" class="bg-gray-50 py-20 scroll-mt-16" x-data="{ area: '{{ array_key_first($areas) }}' }">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h2 class="text-3xl md:text-5xl font-bold text-gray-900 mb-4">Find your role</h2>
        <p class="text-gray-600 text-lg max-w-2xl mb-8 leading-relaxed">On the trail, at the finish line or behind a camera. Tell us up to 3 that interest you when you apply. Roles vary by race.</p>

        <div class="flex flex-wrap gap-2 mb-8">
            @foreach($areas as $key => $label)
            <button type="button" @click="area = '{{ $key }}'" :aria-pressed="area === '{{ $key }}'"
                class="text-base font-semibold px-4 py-2 rounded-full border transition-colors"
                :class="area === '{{ $key }}' ? 'bg-orange-600 border-orange-600 text-white' : 'border-gray-300 text-gray-700 hover:text-gray-900 hover:border-gray-900'">
                {{ $label }}
            </button>
            @endforeach
        </div>

        @foreach($areas as $key => $label)
        <div x-show="area === '{{ $key }}'" @if(! $loop->first) x-cloak @endif class="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-12 items-start">
            <img src="{{ asset('images/volunteer/' . $photos[$key]['file'] . '.webp') }}" alt="{{ $photos[$key]['alt'] }}" loading="lazy"
                class="w-full aspect-[3/2] object-cover rounded-2xl lg:sticky lg:top-24">
            <ul class="divide-y divide-gray-200/60 border-y border-gray-200/60">
                @foreach($roles->where('category', $key) as $role)
                <li class="py-5">
                    <h3 class="text-gray-900 font-bold text-xl mb-1">{{ $role->name }}</h3>
                    <p class="text-gray-600 text-base leading-relaxed">{{ $role->description }}</p>
                    @unless($hasApplied)
                    <a href="{{ route('volunteer.apply', ['role' => $role->id]) }}" class="inline-block mt-2 text-orange-700 font-semibold hover:text-orange-800 hover:underline"
                        aria-label="I'm interested in {{ $role->name }}">I'm interested</a>
                    @endunless
                </li>
                @endforeach
            </ul>
        </div>
        @endforeach
    </div>
</section>

{{-- ========================================================
         HOW IT WORKS
    ======================================================== --}}
<section class="bg-white py-20">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h2 class="text-3xl md:text-5xl font-bold text-gray-900 mb-10">How it works</h2>
        <ol class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
            @foreach([
                ['Apply', 'Tell us about yourself and the roles that interest you. It takes a few minutes.'],
                ['Get approved', 'Our team reads every application and emails you a decision.'],
                ['Choose a race to volunteer at', 'We email you when a race needs volunteers. You tell us the roles and hours that suit you.'],
                ['Race day', 'Work your shift with the crew, then claim what you earned.'],
            ] as $i => [$title, $text])
            <li class="border-t-2 border-orange-600 pt-5">
                <h3 class="text-gray-900 font-bold text-xl mb-2">{{ $i + 1 }}. {{ $title }}</h3>
                <p class="text-gray-600 text-lg leading-relaxed">{{ $text }}</p>
            </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- ========================================================
         GROUPS
    ======================================================== --}}
<section id="groups" class="bg-gray-50 py-20 scroll-mt-16">
    <div class="mx-auto px-8 grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-16 items-center" style="max-width:1280px;">
        <div>
            <h2 class="text-3xl md:text-5xl font-bold text-gray-900 mb-4">Bring your running club</h2>
            <p class="text-gray-600 text-lg leading-relaxed mb-4">Groups that complete 90 verified volunteer hours together may receive <strong class="text-gray-900">3 free race kits</strong> for TGC100 or a selected upcoming event, on top of what each person earns. Give them to any member of your group.</p>
            <p class="text-gray-600 text-lg leading-relaxed">You also get space for your team banner at the race base or an aid station, and your logo on our website, social media, race briefing and media launch.</p>
        </div>

        <div class="bg-white border border-gray-200 rounded-2xl p-6 md:p-8"
            x-data="{
                people: 10,
                hours: 6,
                get total() { return Math.max(0, (parseInt(this.people) || 0) * (parseInt(this.hours) || 0)); },
            }">
            <h3 class="text-gray-900 font-bold text-xl mb-5">How close is your group?</h3>
            <div class="grid grid-cols-2 gap-4 mb-6">
                <div>
                    <label for="groupPeople" class="block text-gray-600 mb-1.5">Volunteers</label>
                    <input id="groupPeople" type="number" min="1" x-model.number="people" class="w-full rounded-lg border-gray-300 text-gray-900 text-lg py-3 px-4 tabular-nums focus:border-orange-600 focus:ring-orange-600">
                </div>
                <div>
                    <label for="groupHours" class="block text-gray-600 mb-1.5">Hours each</label>
                    <input id="groupHours" type="number" min="1" x-model.number="hours" class="w-full rounded-lg border-gray-300 text-gray-900 text-lg py-3 px-4 tabular-nums focus:border-orange-600 focus:ring-orange-600">
                </div>
            </div>
            <div class="h-2 bg-gray-200 rounded-full overflow-hidden mb-4">
                <div class="h-full bg-orange-600 transition-all duration-300" :style="`width: ${Math.min(100, total / 90 * 100)}%`"></div>
            </div>
            <p class="text-lg text-gray-600" aria-live="polite">
                <strong class="text-gray-900 tabular-nums" x-text="total + ' of 90 hours.'"></strong>
                <span x-text="total >= 90 ? 'You would qualify for 3 race kits.' : (90 - total) + ' more to go.'"></span>
            </p>
        </div>
    </div>
</section>

{{-- ========================================================
         QUESTIONS
    ======================================================== --}}
<section class="bg-white py-20">
    <div class="mx-auto px-8 grid grid-cols-1 lg:grid-cols-[1fr_2fr] gap-8 lg:gap-16" style="max-width:1280px;">
        <h2 class="text-3xl md:text-5xl font-bold text-gray-900">Good to know</h2>
        <div class="divide-y divide-gray-200/60 border-y border-gray-200/60">
            @foreach([
                'When is the next race?' => "We're not looking for volunteers for a race right now. Apply today, and we'll email you when we are.",
                'Do I need experience?' => 'Not for every role. Experience in races, sports, events or the outdoors helps, and medical roles need the right training. We place you where you fit.',
                'Do I have to be a runner?' => 'No. Many roles are at the race base, on the road or at the finish line.',
                'How long is a shift?' => 'It depends on your role. Benefits start at 3 hours, and you choose your preferred hours for each race.',
                'Will I get the role I pick?' => 'Roles are assigned for each race. We look at the ones you prefer first, but it depends on what the race needs, your skills and open slots.',
            ] as $question => $answer)
            <details class="group py-5">
                <summary class="flex items-center justify-between gap-4 cursor-pointer list-none text-gray-900 font-bold text-xl [&::-webkit-details-marker]:hidden">
                    {{ $question }}
                    <x-heroicon-o-chevron-down class="stroke-2 w-5 h-5 text-orange-700 flex-none transition-transform group-open:rotate-180" />
                </summary>
                <p class="text-gray-600 text-lg leading-relaxed mt-3 max-w-2xl">{{ $answer }}</p>
            </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ========================================================
         CLOSING CALL TO ACTION
    ======================================================== --}}
<section class="bg-white py-20">
    <div class="mx-auto px-8 grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-16 items-center" style="max-width:1280px;">
        <img src="{{ asset('images/volunteer/aid-supplies.webp') }}" alt="Two volunteers carrying crates of aid station supplies" loading="lazy" class="w-full aspect-[3/2] object-cover rounded-2xl">
        <div>
            <h2 class="text-4xl md:text-6xl font-black text-gray-900 mb-5">Be a villager.</h2>
            <p class="text-gray-600 text-xl mb-8 leading-relaxed">Someone out there will remember the person who handed them water at the hardest part of their race.</p>
            <a href="{{ $ctaUrl }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">{{ $ctaLabel }}</a>
        </div>
    </div>
</section>

@endsection
