@extends('layouts.admin')
@section('title', 'Volunteer Application Detail')

@section('content')

<div class="mb-6">
    <a href="{{ route(request('from') === 'volunteers' ? 'admin.volunteers.index' : 'admin.volunteer-applications.index') }}"
        class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        {{ request('from') === 'volunteers' ? 'Back to Volunteers' : 'Back to Volunteer Applications' }}
    </a>
</div>

@php
$badgeList = function (?array $items) {
    if (empty($items)) {
        return '<p class="text-sm text-gray-400">None selected.</p>';
    }
    $badges = collect($items)->map(fn($item) => '<span class="inline-flex items-center px-2 py-1 bg-gray-50 border border-gray-200 text-gray-700 text-xs font-medium rounded-md">' . e($item) . '</span>')->implode(' ');
    return '<div class="flex flex-wrap gap-1.5">' . $badges . '</div>';
};
@endphp

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Left column --}}
    <div class="lg:col-span-2 space-y-6">

        {{-- Header card --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
                <div class="flex items-center gap-4">
                <x-avatar :user="$application->user" :name="$application->full_name" class="w-16 h-16 text-2xl" />
                <div>
                    <h2 class="text-xl font-bold text-gray-900">{{ $application->full_name }}</h2>
                    @if($application->volunteer_code)<p class="text-sm font-medium text-gray-700">{{ $application->volunteer_code }}</p>@endif
                    <p class="text-sm text-gray-500">{{ $application->email }}</p>
                </div>
                </div>
                <span class="text-xs text-gray-400 whitespace-nowrap">
                    Submitted {{ $application->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 pt-4 border-t border-gray-100">
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Mobile</p>
                    <p class="text-sm font-medium text-gray-800">{{ $application->mobile_number }}</p>
                </div>
                <div class="col-span-2">
                    <p class="text-xs text-gray-400 mb-0.5">City / Province</p>
                    <p class="text-sm font-medium text-gray-800">{{ $application->city_province }}</p>
                </div>
                @php($small = 'px-3 py-1.5 border text-xs font-medium rounded-lg shadow-sm transition-colors')
                <div x-data="{ editing: false }">
                    <p class="text-xs text-gray-400 mb-0.5">Shirt Size</p>
                    <div x-show="!editing" class="flex items-center gap-3">
                        <p class="text-sm font-medium text-gray-800">{{ $application->shirt_size }}</p>
                        <button type="button" x-ref="open" @click="editing = true; $nextTick(() => $refs.size.focus())" aria-label="Change shirt size"
                            class="{{ $small }} border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Change</button>
                    </div>
                    <form method="POST" action="{{ route('admin.volunteer-applications.shirt-size', $application) }}" x-show="editing" style="display: none;"
                        @keydown.escape="editing = false; $nextTick(() => $refs.open.focus())" class="flex flex-wrap items-center gap-2 mt-1">
                        @csrf
                        @method('PATCH')
                        <select name="shirt_size" x-ref="size" aria-label="Shirt size" class="rounded-lg border border-gray-200 text-sm pl-3 pr-8 py-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            @foreach(config('volunteer.options.shirt_size') as $size)<option @selected($size === $application->shirt_size)>{{ $size }}</option>@endforeach
                        </select>
                        <button type="submit" class="{{ $small }} border-indigo-600 bg-indigo-600 text-white hover:bg-indigo-700">Save</button>
                        <button type="button" @click="editing = false; $nextTick(() => $refs.open.focus())" class="{{ $small }} border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancel</button>
                    </form>
                </div>
                @if($application->preferred_hours) {{-- only older forms asked this --}}
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Preferred Hours</p>
                    <p class="text-sm font-medium text-gray-800">{{ $application->preferred_hours }}</p>
                </div>
                @endif
                @if($application->available_dates)
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Date(s) Available</p>
                    {!! $badgeList($application->available_dates) !!}
                </div>
                @endif
            </div>
        </div>

        {{-- In their own words (newer applications only) --}}
        @if($application->motivation)
        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-gray-800">About the Applicant</h3>
            @foreach([
                'Why they want to volunteer' => $application->motivation,
                'What they would bring'      => $application->contribution,
                'How they heard about us'    => $application->heard_from,
                'Helps us place them'        => $application->placement_notes,
            ] as $label => $answer)
            @if($answer)
            <div>
                <p class="text-xs text-gray-400 mb-0.5">{{ $label }}</p>
                <p class="text-sm text-gray-800 whitespace-pre-line break-words">{{ $answer }}</p>
            </div>
            @endif
            @endforeach
        </div>
        @endif

        {{-- Running background --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-sm font-semibold text-gray-800 mb-4">Running Background</h3>

            <div class="mb-4">
                <p class="text-xs text-gray-400 mb-1.5">Running Experience</p>
                {!! $badgeList($application->running_experience) !!}
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Years of Running Experience</p>
                    <p class="text-sm font-medium text-gray-800">{{ $application->years_running }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Longest Trail Run</p>
                    <p class="text-sm font-medium text-gray-800">{{ $application->longest_trail_run ?: '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Longest Distance (Any Discipline)</p>
                    <p class="text-sm font-medium text-gray-800">{{ $application->longest_distance ?: '—' }}</p>
                </div>
            </div>
        </div>

        {{-- Event & volunteer experience --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-gray-800">Event &amp; Volunteer Experience</h3>
            <div>
                <p class="text-xs text-gray-400 mb-1.5">Previous Race / Event Experience</p>
                {!! $badgeList($application->previous_event_experience) !!}
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1.5">Previous Volunteer / Event Roles</p>
                {!! $badgeList($application->previous_volunteer_roles) !!}
                @if($application->previous_roles_other)
                <p class="text-sm text-gray-800 mt-2">Other: {{ $application->previous_roles_other }}</p>
                @endif
            </div>
        </div>

        {{-- Skills & readiness --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-gray-800">Skills &amp; Readiness</h3>
            <div>
                <p class="text-xs text-gray-400 mb-1.5">Skills &amp; Certifications</p>
                {!! $badgeList($application->skills_certifications) !!}
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1.5">Physical &amp; Outdoor Readiness</p>
                {!! $badgeList($application->physical_readiness) !!}
            </div>
        </div>

    </div>

    {{-- Right column --}}
    <div class="space-y-4">

        @include('admin.volunteer_applications._decision')

        {{-- Roles --}}
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="text-sm font-semibold text-gray-800 mb-1">Interested In</h3>
            <p class="text-sm text-gray-700">
                {{ implode(', ', $application->roleNames()) }}
            </p>
        </div>

        {{-- Consent. Only older forms asked this, and all of them required the shift commitment. --}}
        @if($application->consent_shift)
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="text-sm font-semibold text-gray-800 mb-3">Consent</h3>
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-gray-500">Can commit to shift length</span>
                    @if($application->consent_shift)
                    <span class="inline-flex items-center px-2 py-0.5 bg-green-50 border border-green-200 text-green-700 text-xs font-medium rounded-md">Agreed</span>
                    @else
                    <span class="inline-flex items-center px-2 py-0.5 bg-gray-50 border border-gray-200 text-gray-500 text-xs font-medium rounded-md">No</span>
                    @endif
                </div>
                @unless($application->motivation) {{-- only the older form asked this --}}
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-gray-500">Understands benefits tied to hours</span>
                    @if($application->consent_benefits)
                    <span class="inline-flex items-center px-2 py-0.5 bg-green-50 border border-green-200 text-green-700 text-xs font-medium rounded-md">Agreed</span>
                    @else
                    <span class="inline-flex items-center px-2 py-0.5 bg-gray-50 border border-gray-200 text-gray-500 text-xs font-medium rounded-md">No</span>
                    @endif
                </div>
                @endunless
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-gray-500">Open to a different role</span>
                    @if($application->consent_alt_role)
                    <span class="inline-flex items-center px-2 py-0.5 bg-green-50 border border-green-200 text-green-700 text-xs font-medium rounded-md">Yes</span>
                    @else
                    <span class="inline-flex items-center px-2 py-0.5 bg-gray-50 border border-gray-200 text-gray-500 text-xs font-medium rounded-md">No</span>
                    @endif
                </div>
            </div>
        </div>
        @endif

        {{-- Contact --}}
        <div class="bg-orange-50 rounded-xl border border-orange-100 p-5">
            <h3 class="text-sm font-semibold text-orange-800 mb-2">Contact Applicant</h3>
            <a href="mailto:{{ $application->email }}" class="text-sm text-orange-700 hover:text-orange-800 break-words">
                {{ $application->email }}
            </a>
            <p class="text-sm text-orange-700 mt-1">{{ $application->mobile_number }}</p>
        </div>

    </div>
</div>

@endsection
