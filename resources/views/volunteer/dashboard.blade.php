@extends('layouts.public')
@section('title', 'My Volunteer Page')
@section('theme', 'light')

@section('content')
<section class="bg-gray-50 min-h-screen pt-32 pb-20">
    <div class="mx-auto px-8" style="max-width:900px;">
        <div class="flex flex-wrap items-start justify-between gap-4 mb-10">
            <div>
                <p class="text-orange-700 text-lg font-semibold uppercase tracking-wider mb-2">RiCON Volunteer</p>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Hi, {{ $user->name }}</h1>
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

        @if($applications->contains('status', \App\Enums\VolunteerApplicationStatus::Approved))
        <h2 class="text-gray-900 font-bold text-2xl mb-4">Volunteer for a race</h2>
        @forelse($races as $race)
        @include('volunteer.partials.race', ['offer' => $offers[$race->id] ?? null])
        @empty
        <p class="bg-white border border-gray-200 rounded-2xl p-6 md:p-8 mb-6 text-gray-600 text-lg">We're not looking for volunteers for a race right now. We'll email you when we are.</p>
        @endforelse
        @endif

        @forelse($applications as $application)
        <article class="bg-white border border-gray-200 rounded-2xl p-6 md:p-8 mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <h2 class="text-gray-900 font-bold text-xl">Volunteer Application</h2>
                <span class="text-sm font-bold px-3 py-1.5 rounded-full {{ $application->status === \App\Enums\VolunteerApplicationStatus::Approved ? 'bg-green-50 text-green-800' : 'bg-orange-50 text-orange-700' }}">{{ $application->status->label() }}</span>
            </div>
            <dl class="space-y-4 text-lg">
                <div>
                    <dt class="text-gray-500 text-sm">Sent</dt>
                    <dd class="text-gray-900">{{ $application->created_at->timezone('Asia/Manila')->format('F j, Y') }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500 text-sm">Roles you're interested in</dt>
                    <dd class="text-gray-900">{{ implode(', ', $application->roleNames()) }}</dd>
                </div>
            </dl>
            @if($application->status !== \App\Enums\VolunteerApplicationStatus::Approved)
            <p class="text-gray-600 mt-5 pt-5 border-t border-gray-200/60">{{ $application->isOpen()
                ? 'Our volunteer team reads every application. We will email you our decision.'
                : "We can't add you to our volunteer crew this time. You're welcome to apply again later." }}</p>
            @endif
            @if($loop->first && $application->status === \App\Enums\VolunteerApplicationStatus::Declined)
            <a href="{{ route('volunteer.apply') }}" class="inline-block mt-3 text-orange-700 font-semibold hover:underline">Apply again</a>
            @endif
        </article>
        @empty
        <div class="bg-white border border-gray-200 rounded-2xl p-8 text-center">
            <p class="text-gray-600 text-lg mb-6">You have not applied to volunteer yet.</p>
            <a href="{{ route('volunteer.apply') }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Apply to Volunteer</a>
        </div>
        @endforelse
    </div>
</section>
@endsection
