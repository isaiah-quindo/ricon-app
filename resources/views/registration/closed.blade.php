@extends('layouts.registration')

@section('title', 'Registration')
@section('heading', $race->opensLater() ? 'Registration opens soon' : 'Registration is closed')
@section('subheading', $race->opensLater()
    ? 'Registration opens on ' . $race->registration_opens_at->timezone(\App\Models\Race::TIMEZONE)->format('F j, Y, g:i A') . ' Philippine time.'
    : 'We are no longer accepting entries for ' . $race->name . '.')

@section('content')
<div class="max-w-xl mx-auto text-center space-y-4">
    @error('race')
    <p class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-800" role="alert">{{ $message }}</p>
    @enderror
    <p class="text-sm text-gray-600">Questions? Email <a href="mailto:{{ $race->contact_email }}" class="font-semibold text-orange-700 hover:underline">{{ $race->contact_email }}</a></p>
    <a href="{{ url('/') }}" class="inline-block text-sm font-semibold text-orange-700 hover:underline">Back to Home</a>
</div>
@endsection
