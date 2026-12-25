@extends('layouts.public')
@section('title', 'Volunteer for ' . $race->name)
@section('theme', 'light')

@section('content')
@php
$max = config('volunteer.max_preferred_roles');
$picked = old('roles', $liked);
$free = old('availability', $offer?->availability ?? []);
$isChange = $offer?->status === \App\Enums\RaceVolunteerStatus::Offered;
@endphp
<section class="bg-gray-50 min-h-screen pt-32 pb-20">
    <div class="mx-auto px-8" style="max-width:900px;">
        <a href="{{ route('volunteer.dashboard') }}" class="inline-flex items-center gap-1.5 -ml-1 py-1 text-base font-medium text-gray-600 hover:text-orange-700 mb-5 transition-colors">
            <x-heroicon-o-chevron-left class="stroke-2 w-5 h-5" /> Back
        </a>
        <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Volunteer for {{ $race->name }}</h1>
        <p class="text-gray-600 text-lg mt-2 mb-8">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>

        @if($errors->any())
        <div role="alert" class="rounded-xl bg-red-50 border border-red-200 text-red-800 text-lg p-4 mb-6">
            @foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach
        </div>
        @endif

        <form method="POST" action="{{ route('volunteer.offer.update', $race) }}" class="bg-white border border-gray-200 rounded-2xl p-6 md:p-9">
            @csrf
            @method('PUT')

            <fieldset class="mb-9" data-max="{{ $max }}">
                <legend class="text-xl font-bold text-gray-900">Which roles would you like?</legend>
                <p class="text-gray-600 mt-1 mb-4">Choose up to {{ $max }}. We'll try to give you one of them, but we may ask you to help somewhere else.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach($roles as $role)
                    <label class="vol-option" style="align-items:flex-start;">
                        <input type="checkbox" name="roles[]" value="{{ $role->id }}" class="mt-1" @checked(in_array($role->id, (array) $picked))>
                        <span><span class="block font-semibold text-gray-900">{{ $role->name }}</span><span class="block text-sm text-gray-600 mt-0.5">{{ $role->description }}</span></span>
                    </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="mb-9">
                <legend class="text-xl font-bold text-gray-900">When can you help?</legend>
                <p class="text-gray-600 mt-1 mb-4">Choose every time you're free. You won't be asked to work all of them.</p>
                <div class="space-y-5">
                    @foreach($days as $day)
                    <div role="group" aria-labelledby="day-{{ $day->toDateString() }}">
                        <p id="day-{{ $day->toDateString() }}" class="font-semibold text-gray-900 mb-2">{{ $day->format('l, F j') }}</p>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                            @foreach($times as $key => [$name, $hours])
                            <label class="vol-option">
                                <input type="checkbox" name="availability[{{ $day->toDateString() }}][]" value="{{ $key }}" @checked(in_array($key, (array) ($free[$day->toDateString()] ?? [])))>
                                <span><span class="block">{{ $name }}</span><span class="block text-sm text-gray-600">{{ $hours }}</span></span>
                            </label>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                </div>
            </fieldset>

            <label for="note" class="block text-xl font-bold text-gray-900">Anything we should know? <span class="font-normal text-gray-600 text-lg">(optional)</span></label>
            <p class="text-gray-600 mt-1 mb-3">For example, if you have a car or want to be with a friend.</p>
            <textarea id="note" name="note" rows="3" maxlength="500" class="vol-input">{{ old('note', $offer?->note) }}</textarea>

            <button type="submit" class="w-full sm:w-auto mt-8 py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">{{ $isChange ? 'Save Changes' : 'Offer to Help' }}</button>
        </form>
    </div>
</section>
<script>
    // Stops a fourth role from being picked. The server checks this too.
    document.querySelectorAll('[data-max]').forEach((group) => {
        const boxes = [...group.querySelectorAll('input')];
        const update = () => {
            const full = boxes.filter((box) => box.checked).length >= Number(group.dataset.max);
            boxes.forEach((box) => box.disabled = full && ! box.checked);
        };
        group.addEventListener('change', update);
        update();
    });
</script>
@include('volunteer.partials.styles')
@endsection
