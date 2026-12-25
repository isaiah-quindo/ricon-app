@extends('layouts.registration')

@section('title', 'Register')
@section('heading', $races->isEmpty() ? 'Registration is closed' : 'Choose your race')
@section('subheading', $races->isEmpty() ? 'No race is open for registration right now. Please check back later.' : 'These races are open for registration.')

@section('content')
<div class="max-w-2xl mx-auto space-y-4">
    @forelse($races as $openRace)
    <a href="{{ route('registration.create', $openRace) }}"
        class="flex items-center justify-between gap-4 bg-white border border-gray-200 rounded-xl p-5 hover:border-orange-600 transition-colors">
        <span>
            <span class="block text-lg font-bold text-gray-900">{{ $openRace->name }}</span>
            <span class="block text-sm text-gray-600 mt-0.5">{{ $openRace->dateLabel() }}{{ $openRace->location ? ', ' . $openRace->location : '' }}</span>
        </span>
        <span class="text-sm font-semibold text-orange-700 flex-shrink-0">Register</span>
    </a>
    @empty
    <p class="text-center"><a href="{{ url('/') }}" class="text-sm font-semibold text-orange-700 hover:underline">Back to Home</a></p>
    @endforelse
</div>
@endsection
