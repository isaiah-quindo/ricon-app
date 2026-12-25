@extends('layouts.public')
@section('title', $race->name)
@section('og_title', $race->name . ' | RiCON')
@section('og_description', $race->name . ', ' . $race->dateLabel() . ($race->location ? ', ' . $race->location : '') . '. See the distances, fees and rules.')

@php
$isFull = $categories->isNotEmpty() && $categories->every->isFull();
$inRaceTime = fn ($time) => $time->timezone(\App\Models\Race::TIMEZONE)->format('F j, Y, g:i A');
$registration = match (true) {
    $race->status === \App\Enums\RaceStatus::Draft => 'Draft. Only admins can see this page.',
    $race->isOver()             => 'This race is finished.',
    $race->opensLater()         => 'Registration opens on ' . $inRaceTime($race->registration_opens_at) . ' Philippine time.',
    ! $race->isRegistrationOpen() => 'Registration is closed.',
    $isFull                     => 'All distances are full.',
    default                     => null, // open
};
@endphp

@section('content')
<section class="relative bg-gradient-to-br from-[#274B35] to-[#0a0a0a] pt-32 pb-16">
    <div class="absolute inset-0 opacity-10" style="background-image:url('/images/pattern-1.svg'); background-size:auto 95px;"></div>
    <div class="relative mx-auto px-8 flex flex-col-reverse md:flex-row md:items-center justify-between gap-10" style="max-width:1280px;">
        <div class="min-w-0">
            @if($race->countdownLabel())<p class="text-orange-400 font-semibold mb-3">{{ $race->countdownLabel() }}</p>@endif
            <h1 class="text-4xl md:text-6xl font-black text-white leading-tight break-words">{{ $race->name }}</h1>
            <p class="text-gray-200 text-lg mt-4">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
            @if($registration)<p class="text-white font-semibold mt-8">{{ $registration }}</p>@endif
            @if(! $registration || $race->isVolunteeringOpen())
            <div class="flex flex-wrap gap-3 mt-8">
                @unless($registration)
                <a href="{{ route('registration.create', $race) }}" class="py-3 px-8 text-sm font-bold rounded-lg border border-orange-600 bg-orange-600 text-white hover:bg-orange-700 transition-colors">Register</a>
                @endunless
                @if($race->isVolunteeringOpen())
                <a href="{{ route('volunteer.index') }}" class="py-3 px-8 text-sm font-bold rounded-lg border border-white/40 text-white hover:border-white transition-colors">Volunteer</a>
                @endif
            </div>
            @endif
        </div>
        @if($race->logo_url)
        <img src="{{ $race->logo_url }}" alt="" class="flex-none w-48 md:w-72 max-h-64 object-contain object-left md:object-center">
        @endif
    </div>
</section>

@if($categories->isNotEmpty())
<section class="bg-[#0d0d0d] py-20">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h2 class="text-3xl md:text-4xl font-bold text-white mb-10">Distances</h2>
        <ul class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
            @foreach($categories as $category)
            @php($early = $category->earlyBirdAt(now()))
            <li class="flex flex-col rounded-2xl border border-white/10 bg-[#161616] p-6">
                <h3 class="text-gray-300 font-semibold break-words">{{ $category->name }}</h3>
                <p class="text-4xl font-black text-white mt-1">{{ $category->distance_km }} <span class="text-xl">KM</span></p>
                @if($category->description)<p class="text-gray-400 mt-3 break-words">{{ $category->description }}</p>@endif
                <dl class="mt-5 space-y-2 text-gray-300">
                    @if($category->elevation_m)
                    <div class="flex justify-between gap-4"><dt class="text-gray-400">Elevation gain</dt><dd>{{ is_numeric($category->elevation_m) ? number_format((float) $category->elevation_m) : $category->elevation_m }} m</dd></div>
                    @endif
                    @if($category->gun_start_at)
                    <div class="flex justify-between gap-4"><dt class="text-gray-400">Start</dt><dd class="text-right">{{ $category->gun_start_at->timezone(\App\Models\Race::TIMEZONE)->format('M j, g:i A') }}</dd></div>
                    @endif
                </dl>
                @unless($race->isOver())
                <div class="mt-auto pt-6">
                    <p class="text-2xl font-bold text-white">₱{{ number_format($category->priceAt(now())) }}</p>
                    @if($category->isFull())
                    <p class="text-red-400 font-semibold mt-1">Full</p>
                    @elseif($early)
                    <p class="text-gray-400 text-sm mt-1">Early bird until {{ $early['ends_at']->timezone(\App\Models\Race::TIMEZONE)->format('M j, Y, g:i A') }}</p>
                    @endif
                </div>
                @endunless
            </li>
            @endforeach
        </ul>
    </div>
</section>
@endif

@if(filled($race->rules))
<section id="rules" class="bg-[#111111] py-20 scroll-mt-16">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h2 class="text-3xl md:text-4xl font-bold text-white mb-8">Rules</h2>
        <div class="max-w-3xl space-y-4 text-gray-300 leading-relaxed break-words [&_h1]:text-2xl [&_h2]:text-xl [&_h3]:text-lg [&_:is(h1,h2,h3)]:font-bold [&_:is(h1,h2,h3)]:text-white [&_:is(h1,h2,h3)]:pt-4 [&_ul]:list-disc [&_ol]:list-decimal [&_:is(ul,ol)]:pl-6 [&_:is(ul,ol)]:space-y-2 [&_strong]:text-white [&_a]:text-orange-500 [&_a]:underline">
            {!! $race->rulesHtml() !!}
        </div>
    </div>
</section>
@endif

<section class="bg-[#0d0d0d] py-16">
    <p class="mx-auto px-8 text-gray-300" style="max-width:1280px;">Questions? Email <a href="mailto:{{ $race->contact_email }}" class="text-orange-500 hover:text-orange-400 font-semibold">{{ $race->contact_email }}</a></p>
</section>
@endsection
