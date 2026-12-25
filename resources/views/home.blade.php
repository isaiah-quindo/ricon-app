@extends('layouts.public')
@section('title', 'Trail Races')

@section('content')
<section x-data="{ offset: 0 }" @scroll.window="offset = window.scrollY * 0.4" class="relative min-h-screen flex items-center justify-center overflow-hidden">
    <x-hero-intro />

    {{-- Background video with parallax --}}
    <div class="absolute left-0 right-0 bg-gray-800 select-none"
        style="top: -25%; height: 150%; will-change: transform;"
        :style="`transform: translateY(${offset}px)`">
        <video class="w-full h-lvh object-cover" poster="/hero-bg.png" autoplay muted loop playsinline preload="auto">
            <source src="/hero-bg.mp4" type="video/mp4">
        </video>
    </div>
    <div data-hero-overlay class="absolute inset-0 bg-black/45"></div>

    <div class="relative z-10 text-center px-8 w-full" style="max-width:1280px;">
        <h1 class="max-w-3xl mx-auto text-4xl md:text-6xl font-black leading-tight text-white mb-5">
            <span class="block overflow-hidden"><span data-hero-line class="inline-block text-pretty">The Trail is Your Story</span></span>
        </h1>
        <p data-hero-sub class="text-white text-lg max-w-2xl mx-auto mb-8">
            From your first 10K to your longest day out, there's a trail here for you.
        </p>
        @if($upcoming->isNotEmpty() || $past->isNotEmpty())
        <a data-hero-cta href="{{ $upcoming->isNotEmpty() ? '#races' : '#past-races' }}" class="py-3 px-8 inline-flex text-sm font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700">{{ $upcoming->isNotEmpty() ? 'See Upcoming Races' : 'See Past Races' }}</a>
        @endif
    </div>
</section>

@include('races._lists')

<x-sponsors-marquee class="bg-[#0d0d0d]" show-all-link />
@endsection
