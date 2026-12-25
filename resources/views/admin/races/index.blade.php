@extends('layouts.admin')
@section('title', 'Races')

@section('content')

<div class="flex items-center justify-between mb-6">
    <p class="text-sm text-gray-500">{{ $races->count() }} {{ Str::plural('race', $races->count()) }}</p>
    <div class="flex items-center gap-2">
        <a href="{{ route('admin.registrations.index', ['race' => 'all']) }}"
           class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">All Registrations</a>
        <a href="{{ route('admin.races.create') }}"
           class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">New Race</a>
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-100">
        <thead class="bg-gray-50">
            <tr>
                @foreach(['Race', 'Date', 'Categories', 'Registrations', 'Status'] as $heading)
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($races as $race)
            <tr class="hover:bg-gray-50 transition-colors">
                <td class="px-6 py-4">
                    <a href="{{ route('admin.races.show', $race) }}" class="text-sm font-semibold text-indigo-600 hover:underline">{{ $race->name }}</a>
                    @if($race->location)<p class="text-xs text-gray-500 mt-0.5">{{ $race->location }}</p>@endif
                </td>
                <td class="px-6 py-4 text-sm text-gray-700 whitespace-nowrap">{{ $race->dateLabel() }}</td>
                <td class="px-6 py-4 text-sm text-gray-700">{{ $race->race_categories_count }}</td>
                <td class="px-6 py-4 text-sm text-gray-700"><a href="{{ route('admin.races.registrations', $race) }}" class="text-indigo-600 hover:underline">{{ number_format($race->registrations_count) }}</a></td>
                <td class="px-6 py-4">@include('admin.races._status')</td>
            </tr>
            @empty
            <tr><td colspan="5" class="px-6 py-12 text-center text-sm text-gray-500">No races yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
