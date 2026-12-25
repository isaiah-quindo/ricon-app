@extends('layouts.public')
@section('title', 'Apply to Volunteer')
@section('theme', 'light')
@section('og_title', 'Apply to Volunteer with RiCON')
@section('og_description', 'Free to join. Tell us about yourself, your experience and the roles you would like.')

@section('content')
<section id="apply" class="bg-gray-50 min-h-screen pt-32 pb-20">
    <div class="mx-auto px-8" style="max-width:1280px;">
        @auth
        {{-- Outside the application form, because forms can't be nested. --}}
        <form id="volLogout" method="POST" action="{{ route('logout') }}" class="hidden">
            @csrf
            <input type="hidden" name="next" value="volunteer.apply">
        </form>
        @endauth

        @if(auth()->user()?->role === 'admin')
        <div class="max-w-md mx-auto bg-white border border-gray-200 rounded-2xl shadow-sm p-6 sm:p-8 text-center">
            <h1 class="text-2xl font-bold text-gray-900 mb-2">You're using an admin account</h1>
            <p class="text-gray-600 leading-relaxed mb-6">To volunteer, log out and apply with a different email.</p>
            @include('volunteer.partials.account', ['class' => 'mb-6'])
            <button type="submit" form="volLogout" class="w-full py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Log Out and Apply</button>
            <a href="{{ route('admin.volunteer-applications.index') }}" class="block w-full mt-3 py-3 px-6 text-lg font-bold rounded-lg border border-gray-300 text-gray-900 hover:border-gray-900 transition-colors">Review Applications</a>
        </div>
        @else
        <a href="{{ route('volunteer.index') }}" class="inline-flex items-center gap-1.5 -ml-1 py-1 text-base font-medium text-gray-600 hover:text-orange-700 mb-5 transition-colors">
            <x-heroicon-o-chevron-left class="stroke-2 w-5 h-5" />
            Back
        </a>
        <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-8">Volunteer Application</h1>

        @if($current)
        <div class="bg-white border border-gray-200 rounded-2xl p-8">
            <p class="text-gray-600 text-lg mb-6">{{ $current->isOpen()
                ? 'You already have an application under review. We will email you our decision.'
                : "You're already a RiCON volunteer. We'll email you when we need volunteers for a race." }}</p>
            <a href="{{ route('volunteer.dashboard') }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Go to My Volunteer Page</a>
        </div>
        @else
        @include('volunteer.partials.form')
        @endif
        @endif
    </div>
</section>

@include('volunteer.partials.styles')
@endsection
