@extends('layouts.account')
@section('title', 'Edit Details')

@section('content')
<section>
    <div class="mx-auto px-6 sm:px-8" style="max-width:900px;">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1.5 -ml-1 py-1 text-base font-medium text-gray-600 hover:text-orange-700 mb-5 transition-colors">
            <x-heroicon-o-chevron-left class="stroke-2 w-5 h-5" /> Back
        </a>
        <h1 class="text-3xl md:text-4xl font-bold text-gray-900 break-words">{{ $entry->first_name }} {{ $entry->last_name }}</h1>
        <p class="text-gray-600 text-lg mt-2 mb-8">{{ $race->name }}, {{ $entry->raceCategory->name }}. You can change these until {{ $race->runnerEditsUntil()->format('F j, Y') }}.</p>

        @if($errors->any())
        <div role="alert" class="rounded-xl bg-red-50 border border-red-200 text-red-800 text-lg p-4 mb-6">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
        @endif

        <form method="POST" action="{{ route('runner.races.update', $entry) }}" class="bg-white border border-gray-200 rounded-2xl p-6 md:p-9">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                @include('volunteer.partials.text', ['name' => 'mobile_number', 'label' => 'Mobile Number', 'type' => 'tel', 'required' => true, 'max' => 20, 'autocomplete' => 'tel', 'value' => old('mobile_number', $entry->mobile_number)])
                @include('volunteer.partials.text', ['name' => 'emergency_contact_name', 'label' => 'Emergency Contact Name', 'required' => true, 'value' => old('emergency_contact_name', $entry->emergency_contact_name)])
                @include('volunteer.partials.text', ['name' => 'emergency_contact_number', 'label' => 'Emergency Contact Number', 'type' => 'tel', 'required' => true, 'max' => 20, 'value' => old('emergency_contact_number', $entry->emergency_contact_number)])
            </div>
            <button type="submit" class="w-full sm:w-auto mt-8 py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Save Details</button>
        </form>
        @if($entry->shirt_size)<p class="text-gray-600 mt-6">Your shirt size is {{ $entry->shirt_size }}. You can't change it here because we order shirts ahead of time.</p>@endif
        <p class="text-gray-600 mt-3">To change your name, birthdate, email or category, write to <a href="mailto:{{ $race->contact_email }}" class="text-orange-700 font-semibold hover:underline [overflow-wrap:anywhere]">{{ $race->contact_email }}</a>.</p>
    </div>
</section>
@include('volunteer.partials.styles')
@endsection
