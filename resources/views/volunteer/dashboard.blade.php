@extends('layouts.public')
@section('title', 'My Volunteer Page')
@section('theme', 'light')

@section('content')
@php
$card = 'bg-white border border-gray-200 rounded-2xl p-6';
$heading = 'text-gray-900 font-bold text-2xl mb-4';
$isOpen = $application?->isOpen();
$date = fn ($time) => $time->timezone(\App\Models\Race::TIMEZONE)->format('F j, Y');
@endphp
<section class="bg-gray-50 min-h-screen pt-32 pb-20">
    <div class="mx-auto px-6 sm:px-8" style="max-width:1120px;">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-10">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 min-w-0">
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Hi, {{ $user->name }}</h1>
                @if($application)<p class="text-sm font-bold px-3 py-1.5 rounded-full {{ $isVolunteer ? 'bg-green-100 text-green-800' : 'bg-orange-100 text-orange-800' }}">{{ $application->status->label() }}</p>@endif
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="py-2 px-4 rounded-lg border border-gray-300 text-gray-900 hover:border-gray-900 transition-colors">Log Out</button>
            </form>
        </div>

        {{-- Set by the link in the verification email. The script drops it from the address, so a refresh hides the note. --}}
        @if(request()->query('verified') === '1')
        <div role="status" class="flex items-center gap-3 rounded-xl bg-green-50 border border-green-200 text-green-800 text-lg font-semibold p-4 mb-6">
            <x-heroicon-o-check-circle class="stroke-2 w-6 h-6 flex-none" />
            Your email is verified.
        </div>
        <script>history.replaceState(null, '', location.pathname);</script>
        @endif

        @foreach(['success' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-orange-50 border-orange-200 text-orange-900'] as $key => $colors)
        @if(session($key))<p role="status" class="rounded-xl border text-lg font-semibold p-4 mb-6 {{ $colors }}">{{ session($key) }}</p>@endif
        @endforeach

        @if(! $application)
        <div class="{{ $card }} md:p-8 text-center">
            <p class="text-gray-600 text-lg mb-6">You have not applied to volunteer yet.</p>
            <a href="{{ route('volunteer.apply') }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Apply to Volunteer</a>
        </div>
        @else
        {{-- First on phones, above their details on wide screens. --}}
        @if($isVolunteer || $isOpen)<div class="lg:hidden mb-10">@include('volunteer.partials.membership_card')</div>@endif
        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_380px] gap-8 items-start">
            <div class="min-w-0 space-y-10">
                @if($isVolunteer)
                @if($mine->isNotEmpty())
                <section>
                    <h2 class="{{ $heading }}">Your races</h2>
                    @foreach($mine as $race)@include('volunteer.partials.race', ['offer' => $offers[$race->id]])@endforeach
                </section>
                @endif

                @if($needing->isNotEmpty() || $mine->isEmpty())
                <section>
                    <h2 class="{{ $heading }}">Volunteer for a race</h2>
                    @forelse($needing as $race)
                    @include('volunteer.partials.race', ['offer' => null])
                    @empty
                    <p class="{{ $card }} md:p-8 text-gray-600 text-lg">We're not looking for volunteers for a race right now. We'll email you when we are.</p>
                    @endforelse
                </section>
                @endif

                @if($past->isNotEmpty())
                <section>
                    <h2 class="{{ $heading }}">Past races</h2>
                    <ul class="bg-white border border-gray-200 rounded-2xl divide-y divide-gray-200/60">
                        @foreach($past as $offer)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-6 py-4">
                            <div>
                                <p class="text-gray-900 font-semibold text-lg">{{ $offer->race->name }}</p>
                                <p class="text-gray-600">{{ $offer->race->dateLabel() }}</p>
                            </div>
                            <p class="text-gray-900">{{ $offer->role?->name }}</p>
                        </li>
                        @endforeach
                    </ul>
                </section>
                @endif
                @elseif($isOpen)
                <section class="{{ $card }} md:p-8">
                    <h2 class="text-gray-900 font-bold text-2xl mb-6">What happens next</h2>
                    <ol class="space-y-6">
                        @foreach([
                            ['done', 'You applied', 'We got your application on ' . $date($application->created_at) . '.'],
                            ['now', 'We review your application', 'Our volunteer team reads every application. We will email you our decision.'],
                            ['later', 'Volunteer for a race', "Once you're approved, races that need volunteers show up here."],
                        ] as [$step, $title, $text])
                        <li class="flex gap-4" @if($step === 'now') aria-current="step" @endif>
                            <span class="flex-none w-9 h-9 rounded-full flex items-center justify-center font-bold {{ ['done' => 'bg-green-100 text-green-800', 'now' => 'bg-orange-600 text-white', 'later' => 'bg-gray-100 text-gray-600'][$step] }}">
                                @if($step === 'done')<x-heroicon-o-check class="stroke-2 w-5 h-5" /><span class="sr-only">Done</span>@else{{ $loop->iteration }}@endif
                            </span>
                            <div>
                                <h3 class="text-gray-900 font-bold text-lg leading-9">{{ $title }}</h3>
                                <p class="text-gray-600 text-lg">{{ $text }}</p>
                            </div>
                        </li>
                        @endforeach
                    </ol>
                </section>
                @else
                <section class="{{ $card }} md:p-8">
                    <h2 class="text-gray-900 font-bold text-2xl mb-3">About your application</h2>
                    <p class="text-gray-600 text-lg">We can't add you to our volunteer crew this time. You're welcome to apply again later.</p>
                    <a href="{{ route('volunteer.apply') }}" class="inline-block mt-4 text-orange-700 text-lg font-semibold hover:underline">Apply again</a>
                </section>
                @endif
            </div>

            <aside class="space-y-6 {{ $isVolunteer ? 'lg:pt-12' : '' }}">
                @if($isVolunteer || $isOpen)<div class="hidden lg:block">@include('volunteer.partials.membership_card')</div>@endif
                <section class="{{ $card }}">
                    @if($isVolunteer || $isOpen)
                    <h2 class="text-gray-900 font-bold text-xl mb-4">My details</h2>
                    @else
                    <div class="text-center pb-5 mb-5 border-b border-gray-200">
                        <x-avatar :user="$user" class="mx-auto mb-3 w-20 h-20 text-3xl" />
                        <h2 class="text-gray-900 font-bold text-xl [overflow-wrap:anywhere]">{{ $user->name }}</h2>
                    </div>
                    @endif
                    <dl class="space-y-3">
                        @foreach([
                            'Email' => $user->email,
                            'Mobile' => $application->mobile_number,
                            'City / Province' => $application->city_province,
                            'Shirt size' => $application->shirt_size,
                            "Roles you're interested in" => implode(', ', $application->roleNames()),
                            ...($isVolunteer || $isOpen ? [] : ['Applied' => $date($application->created_at)]),
                        ] as $label => $value)
                        <div>
                            <dt class="text-gray-500 text-sm">{{ $label }}</dt>
                            <dd class="text-gray-900 [overflow-wrap:anywhere]">{{ $value ?: 'Not set' }}</dd>
                        </div>
                        @endforeach
                    </dl>
                    @if($isVolunteer || $isOpen)<a href="{{ route('volunteer.details.edit') }}" class="block text-center mt-6 py-2 px-4 rounded-lg border border-gray-300 text-gray-900 font-semibold hover:border-gray-900 transition-colors">Edit My Details</a>@endif
                </section>
                <p class="text-gray-600 px-6">Questions? Email us at <a href="mailto:partnership@ricon.ph" class="text-orange-700 font-semibold hover:underline">partnership@ricon.ph</a>.</p>
            </aside>
        </div>
        @endif
    </div>
</section>
@endsection
