@extends('layouts.account')
@section('title', 'My Dashboard')

@section('content')
@php
$card = 'bg-white border border-gray-200 rounded-2xl';
$heading = 'text-gray-900 font-bold text-xl mb-4';
$isOpen = $application?->isOpen();
$hasCard = $isVolunteer || $isOpen;
$date = fn ($time) => $time->timezone(\App\Models\Race::TIMEZONE)->format('F j, Y');
@endphp
<div class="mx-auto px-6 sm:px-8" style="max-width:1120px;">
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-8 break-words">Hi, {{ $user->name }}</h1>

    {{-- Set by the link in the verification email. The script drops it from the address, so a refresh hides the note. --}}
    @if(request()->query('verified') === '1')
    <p role="status" class="rounded-xl border bg-green-50 border-green-200 text-green-800 text-lg font-semibold p-4 mb-6">Your email is verified.</p>
    <script>history.replaceState(null, '', location.pathname);</script>
    @endif
    @foreach(['success' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-orange-50 border-orange-200 text-orange-900'] as $key => $colors)
    @if(session($key))<p role="status" class="rounded-xl border text-lg font-semibold p-4 mb-6 {{ $colors }}">{{ session($key) }}</p>@endif
    @endforeach

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_340px] gap-x-10 gap-y-10 items-start">
        <div class="min-w-0 space-y-10">
            @if($comingUp->isNotEmpty())
            <section>
                <h2 class="{{ $heading }}">Coming up</h2>
                <div class="space-y-5">
                    @foreach($comingUp as $item)
                    @if($item instanceof \App\Models\Registration)
                    @include('runner.partials.entry', ['entry' => $item])
                    @else
                    @include('volunteer.partials.race', ['offer' => $item, 'race' => $item->race])
                    @endif
                    @endforeach
                </div>
            </section>
            @endif

            @if($groups->isNotEmpty())
            <section>
                <h2 class="{{ $heading }}">Groups you registered</h2>
                <div class="space-y-5">@foreach($groups as $group)@include('runner.partials.group')@endforeach</div>
            </section>
            @endif

            @if($openRaces->isNotEmpty() || ($comingUp->isEmpty() && $groups->isEmpty()))
            <section>
                <h2 class="{{ $heading }}">Run a race</h2>
                @if($openRaces->isNotEmpty())
                <ul class="{{ $card }} divide-y divide-gray-200/60">
                    @foreach($openRaces as $race)
                    @include('runner.partials.open_race', ['url' => route('registration.create', $race), 'action' => $enteredRaceIds->contains($race->id) ? 'Add a Runner' : 'Register'])
                    @endforeach
                </ul>
                @else
                <p class="{{ $card }} p-6 text-gray-600 text-lg">No races are open for registration right now. Races you register for with <strong class="text-gray-900 [overflow-wrap:anywhere]">{{ $user->email }}</strong> show up here.</p>
                @endif
            </section>
            @endif

            @if($isVolunteer && ($needing->isNotEmpty() || ! $isHelping))
            <section>
                <h2 class="{{ $heading }}">Volunteer for a race</h2>
                @if($needing->isNotEmpty())
                <ul class="{{ $card }} divide-y divide-gray-200/60">
                    @foreach($needing as $race)
                    @include('runner.partials.open_race', ['url' => route('volunteer.offer.edit', $race), 'action' => 'Apply', 'note' => $enteredRaceIds->contains($race->id) ? 'You have an entry in this race.' : null])
                    @endforeach
                </ul>
                @else
                <p class="{{ $card }} p-6 text-gray-600 text-lg">We're not looking for volunteers for a race right now. We'll email you when we are.</p>
                @endif
            </section>
            @endif

            @if($past->isNotEmpty())
            <section>
                <h2 class="{{ $heading }}">Past races</h2>
                <ul class="{{ $card }} divide-y divide-gray-200/60">
                    @foreach($past as $row)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-6 py-4">
                        <div class="min-w-0">
                            <p class="text-gray-900 font-semibold">{{ $row['race']->name }}</p>
                            <p class="text-gray-600 break-words">{{ $row['race']->dateLabel() }}. {{ $row['what'] }}</p>
                        </div>
                        <p class="text-gray-900 tabular-nums">{{ $row['result'] }}</p>
                    </li>
                    @endforeach
                </ul>
            </section>
            @endif
        </div>

        {{-- First on phones when it holds their membership card. --}}
        <aside class="min-w-0 space-y-6 {{ $hasCard ? 'order-first lg:order-none' : '' }} lg:pt-11">
            @if($hasCard)
            @include('volunteer.partials.membership_card')
            <a href="{{ route('account.edit') }}" class="inline-block text-orange-700 font-semibold hover:underline">Edit My Details</a>
            @endif

            @includeWhen($isVolunteer || $credits->earned()->isNotEmpty(), 'volunteer.partials.credits')

            @if($isOpen)
            <section class="{{ $card }} p-6">
                <h2 class="text-gray-900 font-bold text-lg mb-4">What happens next</h2>
                <ol class="space-y-4">
                    @foreach([
                        ['done', 'You applied', 'We got your application on ' . $date($application->created_at) . '.'],
                        ['now', 'We review it', "We'll email you our decision."],
                        ['later', 'You pick a race', "Once you're approved, races that need volunteers show up here."],
                    ] as [$step, $title, $text])
                    <li class="flex gap-3" @if($step === 'now') aria-current="step" @endif>
                        <span class="flex-none w-7 h-7 rounded-full flex items-center justify-center text-sm font-bold {{ ['done' => 'bg-green-100 text-green-800', 'now' => 'bg-orange-600 text-white', 'later' => 'bg-gray-100 text-gray-600'][$step] }}">
                            @if($step === 'done')<x-heroicon-o-check class="stroke-2 w-4 h-4" /><span class="sr-only">Done</span>@else{{ $loop->iteration }}@endif
                        </span>
                        <div>
                            <p class="text-gray-900 font-semibold leading-7">{{ $title }}</p>
                            <p class="text-gray-600">{{ $text }}</p>
                        </div>
                    </li>
                    @endforeach
                </ol>
            </section>
            @elseif(! $isVolunteer)
            <section class="{{ $card }} overflow-hidden">
                @if($application)
                <div class="p-6">
                    <h2 class="text-gray-900 font-bold text-lg mb-2">About your application</h2>
                    <p class="text-gray-600">We can't add you to our volunteer crew this time. You're welcome to apply again later.</p>
                    <a href="{{ route('volunteer.apply') }}" class="inline-block mt-4 text-orange-700 font-semibold hover:underline">Apply again</a>
                </div>
                @else
                <img src="/images/volunteer/finish-award.webp" alt="A volunteer placing a medal on a finisher" loading="lazy" class="w-full aspect-[2/1] object-cover">
                <div class="p-6">
                    <h2 class="text-gray-900 font-bold text-lg mb-2">Become a volunteer</h2>
                    <p class="text-gray-600">Help at a race and join the RiCON crew.</p>
                    <a href="{{ route('volunteer.index') }}" class="inline-block mt-4 text-orange-700 font-semibold hover:underline">See how it works</a>
                </div>
                @endif
            </section>
            @endif
        </aside>
    </div>
</div>
@endsection
