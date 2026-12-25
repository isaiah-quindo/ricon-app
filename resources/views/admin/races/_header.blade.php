{{-- Race title and tabs, shown on every page inside a race. $tab — overview, categories, registrations, groups or volunteers --}}
@php
$grayButton = 'px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors';
$missing = $race->missingToOpen();
$tabs = [
    'overview'      => ['Overview', route('admin.races.show', $race), null],
    'categories'    => ['Categories', route('admin.races.categories.index', $race), $race->raceCategories()->count()],
    'registrations' => ['Registrations', route('admin.races.registrations', $race), $race->registrations()->count()],
    'groups'        => ['Groups', route('admin.races.registration-groups', $race), \App\Models\RegistrationGroup::groups()->forRace($race)->count()],
    'volunteers'    => ['Volunteers', route('admin.races.volunteers.index', $race), $race->raceVolunteers()->active()->count()],
];
@endphp

<a href="{{ route('admin.races.index') }}" class="flex w-fit items-center gap-1.5 mb-4 text-sm text-gray-500 hover:text-gray-700 transition-colors"><x-heroicon-o-chevron-left class="w-4 h-4 stroke-2" /> All races</a>

<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-bold text-gray-900">{{ $race->name }}</h1>
            @include('admin.races._status')
        </div>
        <p class="text-sm text-gray-600 mt-1">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ $race->publicUrl() }}" target="_blank" class="{{ $grayButton }}">View Public Page</a>
        <a href="{{ route('registration.create', $race) }}" target="_blank" class="{{ $grayButton }}">View Registration Form</a>
        <a href="{{ route('admin.races.edit', $race) }}" class="{{ $grayButton }}">Edit</a>
        <form method="POST" action="{{ route('admin.races.updateStatus', $race) }}">
            @csrf
            @method('PATCH')
            @if($race->status === \App\Enums\RaceStatus::Open)
            <button name="status" value="closed" class="{{ $grayButton }}">Close Registration</button>
            @else
            <button name="status" value="open" @disabled($missing)
                class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">Open Registration</button>
            @endif
        </form>
    </div>
</div>

@if($missing)
<div class="mt-5 bg-amber-50 border border-amber-200 rounded-lg p-4 text-sm text-amber-900">
    <p class="font-semibold">Add these before opening registration:</p>
    <ul class="list-disc pl-5 mt-1">
        @foreach($missing as $item)<li>{{ $item }}</li>@endforeach
    </ul>
</div>
@endif

<nav class="flex gap-6 overflow-x-auto mt-5 mb-6 border-b border-gray-200" aria-label="{{ $race->name }}">
    @foreach($tabs as $key => [$label, $url, $count])
    <a href="{{ $url }}" @if($tab === $key) aria-current="page" @endif
        class="flex-shrink-0 pb-3 border-b-2 text-sm font-medium transition-colors {{ $tab === $key ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-600 hover:text-gray-900 hover:border-gray-300' }}">
        {{ $label }}
        @isset($count)<span class="ml-1 text-xs text-gray-500">{{ number_format($count) }}</span>@endisset
    </a>
    @endforeach
</nav>
