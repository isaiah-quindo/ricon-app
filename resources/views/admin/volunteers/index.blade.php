@extends('layouts.admin')
@section('title', 'Volunteers')

@section('content')
@php
$filtering = request()->anyFilled(['search', 'role', 'shirt_size']);
$select = 'w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 pl-3 pr-8 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500';
$head = 'px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap';
@endphp

<form method="GET" action="{{ route('admin.volunteers.index') }}"
    class="bg-white rounded-xl border border-gray-200 p-4 mb-4 flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-48">
        <label for="search" class="block text-xs font-medium text-gray-500 mb-1.5">Search</label>
        <input type="text" id="search" name="search" value="{{ request('search') }}" placeholder="Name, email, mobile or ID"
            class="w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
    </div>
    <div class="w-full sm:w-52">
        <label for="role" class="block text-xs font-medium text-gray-500 mb-1.5">Interested in</label>
        <select id="role" name="role" class="{{ $select }}">
            <option value="">All roles</option>
            @foreach($roles as $role)
            <option value="{{ $role }}" @selected(request('role') === $role)>{{ $role }}</option>
            @endforeach
        </select>
    </div>
    <div class="w-full sm:w-32">
        <label for="shirt_size" class="block text-xs font-medium text-gray-500 mb-1.5">Shirt size</label>
        <select id="shirt_size" name="shirt_size" class="{{ $select }}">
            <option value="">All sizes</option>
            @foreach($sizes as $size)
            <option value="{{ $size }}" @selected(request('shirt_size') === $size)>{{ $size }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex items-center gap-2">
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Filter</button>
        @if($filtering)
        <a href="{{ route('admin.volunteers.index') }}" class="px-4 py-2 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Clear</a>
        @endif
        <a href="{{ route('admin.volunteers.export', request()->query()) }}" class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">Export CSV</a>
    </div>
</form>

<p class="text-sm text-gray-900 text-right mb-4 px-4">
    {{ $volunteers->total() }} {{ Str::plural('volunteer', $volunteers->total()) }}@if($filtering) ({{ $total }} total)@endif
</p>

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-100">
            <thead class="bg-gray-50">
                <tr>
                    @foreach(['ID', 'Name', 'City / Province', 'Shirt', 'Interested in', 'Credit left', 'Date approved', 'Actions'] as $column)
                    <th class="{{ $head }}">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
                @forelse($volunteers as $volunteer)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-4 whitespace-nowrap font-medium text-gray-900">{{ $volunteer->volunteer_code }}</td>
                    <td class="px-4 py-4">
                        <div class="flex items-center gap-3">
                        <x-avatar :user="$volunteer->user" :name="$volunteer->full_name" class="w-10 h-10 text-sm" />
                        <div>
                        <p class="font-semibold text-gray-900">{{ $volunteer->full_name }}</p>
                        <a href="mailto:{{ $volunteer->email }}" class="block max-w-52 [overflow-wrap:anywhere] text-xs text-gray-500 hover:text-indigo-600 hover:underline">{{ $volunteer->email }}</a>
                        </div>
                        </div>
                    </td>
                    <td class="px-4 py-4">{{ $volunteer->city_province }}</td>
                    <td class="px-4 py-4">{{ $volunteer->shirt_size }}</td>
                    <td class="px-4 py-4 min-w-48">{{ implode(', ', $volunteer->roleNames()) }}</td>
                    <td class="px-4 py-4">{{ $credits[$volunteer->id] ?? 'None' }}</td>
                    <td class="px-4 py-4 whitespace-nowrap">{{ $volunteer->reviewed_at?->timezone('Asia/Manila')->format('M j, Y') }}</td>
                    <td class="px-4 py-4 text-right">
                        <a href="{{ route('admin.volunteer-applications.show', [$volunteer, 'from' => 'volunteers']) }}"
                            class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors whitespace-nowrap" aria-label="View application from {{ $volunteer->full_name }}">View</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="px-5 py-12 text-center text-gray-500">
                        @if($total)
                        No volunteers match these filters.
                        @else
                        No volunteers yet. People appear here once you approve their <a href="{{ route('admin.volunteer-applications.index') }}" class="text-indigo-600 hover:underline">application</a>.
                        @endif
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($volunteers->hasPages())
    <div class="px-5 py-4 border-t border-gray-100">{{ $volunteers->links() }}</div>
    @endif
</div>
@endsection
