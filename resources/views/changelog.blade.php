@extends('layouts.public')
@section('title', 'Changelog')
@section('og_title', 'Changelog | RiCON')
@section('og_description', "What's new on the RiCON website.")

@section('content')
<div class="bg-[#0d0d0d] pt-36 pb-24">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h1 class="text-4xl md:text-5xl font-black text-white">Changelog</h1>
        <p class="text-gray-300 text-lg mt-4">What's new on the RiCON website.</p>

        @foreach(config('changelog') as $release)
        <article id="v{{ $release['version'] }}" class="grid md:grid-cols-[14rem_1fr] gap-x-12 gap-y-6 mt-16 pt-12 border-t border-white/10 scroll-mt-16">
            <header>
                <h2 class="text-3xl font-bold text-white">v{{ $release['version'] }}</h2>
                <time datetime="{{ $release['date'] }}" class="block text-gray-400 mt-1">{{ \Carbon\CarbonImmutable::parse($release['date'])->format('F j, Y') }}</time>
            </header>
            <div class="max-w-2xl">
                <p class="text-white text-xl leading-relaxed">{{ $release['summary'] }}</p>
                @foreach($release['changes'] as $area => $changes)
                <h3 class="text-lg font-bold text-white mt-10 mb-3">{{ $area }}</h3>
                <ul class="list-disc pl-5 space-y-2 text-gray-300 leading-relaxed marker:text-orange-500">
                    @foreach($changes as $change)<li>{{ $change }}</li>@endforeach
                </ul>
                @endforeach
            </div>
        </article>
        @endforeach
    </div>
</div>
@endsection
