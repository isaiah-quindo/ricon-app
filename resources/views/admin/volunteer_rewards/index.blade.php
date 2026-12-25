@extends('layouts.admin')
@section('title', 'Volunteer Rewards')

@section('content')
<div class="max-w-4xl">
    <h1 class="text-xl font-semibold text-gray-900">Volunteer rewards</h1>
    <p class="text-sm text-gray-600 mt-1 mb-6">What volunteers earn for the hours you record at each race. They get the highest reward they reach, not both. Changes don't affect hours already recorded, and new races start with the same numbers as the race before.</p>

    <div class="space-y-5">
        @forelse($races as $race)
        @php
        $failed = old('race') === $race->id;
        $chosen = $failed ? (array) old('free_kit', []) : $race->raceCategories->where('free_kit', true)->pluck('id')->all();
        @endphp
        <form id="race-{{ $race->id }}" method="POST" action="{{ route('admin.volunteer-rewards.update', $race) }}" aria-labelledby="name-{{ $race->id }}"
            class="bg-white rounded-xl border border-gray-200 p-5 sm:p-6 scroll-mt-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="race" value="{{ $race->id }}">
            <h2 id="name-{{ $race->id }}" class="text-base font-semibold text-gray-900">{{ $race->name }}</h2>
            <p class="text-sm text-gray-600 mt-0.5">{{ $race->dateLabel() }}</p>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mt-5">
                @foreach(['credit_hours' => ['Hours for race credit', 0.25, 0.25], 'credit_amount' => ['Credit amount (₱)', 0, 0.01], 'kit_hours' => ['Hours for a free race kit', 0.25, 0.25]] as $field => [$label, $min, $step])
                @php $error = $failed ? $errors->first($field) : null; @endphp
                <div>
                    <label for="{{ $field }}-{{ $race->id }}" class="block text-sm font-medium text-gray-700 mb-1.5">{{ $label }}</label>
                    <input type="number" id="{{ $field }}-{{ $race->id }}" name="{{ $field }}" value="{{ $failed ? old($field) : $race->$field }}" min="{{ $min }}" step="{{ $step }}" required
                        @if($error) aria-invalid="true" aria-describedby="{{ $field }}-{{ $race->id }}-error" @endif
                        class="w-full rounded-lg border {{ $error ? 'border-red-400' : 'border-gray-200' }} text-sm text-gray-900 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                    @if($error)<p id="{{ $field }}-{{ $race->id }}-error" class="mt-1.5 text-xs text-red-600" role="alert">{{ $error }}</p>@endif
                </div>
                @endforeach
            </div>

            @unless($race->isOver())
            <fieldset class="mt-5">
                <legend class="text-sm font-medium text-gray-700">A free race kit can be used for</legend>
                @if($race->raceCategories->isEmpty())
                <p class="text-sm text-gray-600 mt-1.5">This race has no categories yet.</p>
                @else
                <div class="flex flex-wrap gap-x-6 gap-y-2.5 mt-2.5">
                    @foreach($race->raceCategories as $category)
                    <label class="flex items-center gap-2 text-sm text-gray-900">
                        <input type="checkbox" name="free_kit[]" value="{{ $category->id }}" @checked(in_array($category->id, $chosen, true)) class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        {{ $category->name }}@unless($category->is_active) <span class="text-gray-500">(hidden)</span>@endunless
                    </label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-600 mt-2.5">It pays the whole entry fee. If none are ticked, free kits can't be used for this race.</p>
                @endif
                @if($failed && $errors->has('free_kit.*'))<p class="mt-1.5 text-xs text-red-600" role="alert">One of those categories no longer exists. Check them and save again.</p>@endif
            </fieldset>
            @endunless

            <button type="submit" class="mt-5 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save</button>
        </form>
        @empty
        <div class="bg-white rounded-xl border border-gray-200 p-10 text-center">
            <p class="text-sm text-gray-600 mb-5">Create a race first, then choose what its volunteers earn.</p>
            <a href="{{ route('admin.races.create') }}" class="inline-block px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Create Race</a>
        </div>
        @endforelse
    </div>
</div>
@endsection
