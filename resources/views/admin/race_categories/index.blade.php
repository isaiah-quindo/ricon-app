@extends('layouts.admin')
@section('title', $race->name . ' Categories')

@section('content')
@include('admin.races._header', ['tab' => 'categories'])

<div class="flex justify-end mb-4">
    <a href="{{ route('admin.races.categories.create', $race) }}" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">New Category</a>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-100">
        <thead class="bg-gray-50">
            <tr>
                @foreach(['Name', 'Distance', 'Price', 'Slots taken', 'Bib start', 'Status', ''] as $heading)
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($categories as $category)
            <tr>
                <td class="px-6 py-4 text-sm font-semibold text-gray-900">{{ $category->name }}</td>
                <td class="px-6 py-4 text-sm text-gray-700">{{ $category->distance_km }} km{{ $category->elevation_m ? " / {$category->elevation_m}m elev." : '' }}</td>
                <td class="px-6 py-4 text-sm text-gray-900">
                    @php
                    $when = fn ($time) => $time->timezone(\App\Models\Race::TIMEZONE)->format('M j, Y g:i A');
                    $current = $category->earlyBirdAt(now());
                    $late = $category->isLateAt(now());
                    @endphp
                    <span class="{{ $current || $late ? 'text-gray-600' : 'font-semibold' }}">₱{{ number_format($category->price, 2) }}</span>
                    @foreach($category->earlyBirds() as $early)
                    <span class="block text-xs whitespace-nowrap {{ $early == $current ? 'font-semibold text-green-700' : 'text-gray-500' }}">Early bird ₱{{ number_format($early['price'], 2) }} {{ $early['ends_at']->isPast() ? 'ended' : 'until' }} {{ $when($early['ends_at']) }}</span>
                    @endforeach
                    @if($category->late_price !== null && $category->late_starts_at)
                    <span class="block text-xs whitespace-nowrap {{ $late ? 'font-semibold text-amber-700' : 'text-gray-500' }}">Late ₱{{ number_format($category->late_price, 2) }} from {{ $when($category->late_starts_at) }}</span>
                    @endif
                </td>
                <td class="px-6 py-4 text-sm text-gray-700">{{ number_format($category->taken_slots) }} of {{ number_format($category->max_slots) }}</td>
                <td class="px-6 py-4 text-sm text-gray-700">{{ $category->bib_start_number }}</td>
                <td class="px-6 py-4 text-sm {{ $category->is_active ? 'text-green-700' : 'text-gray-500' }}">{{ $category->is_active ? 'Active' : 'Inactive' }}</td>
                <td class="px-6 py-4">
                    <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('admin.race-categories.edit', $category) }}" class="px-3 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">Edit</a>
                        @if($category->registrations_count === 0)
                        <form method="POST" action="{{ route('admin.race-categories.destroy', $category) }}" data-confirm="Delete {{ $category->name }}?"
                            data-confirm-message="This cannot be undone."
                            data-confirm-label="Delete Category"
                            data-confirm-tone="red">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 text-xs font-medium text-red-600 bg-red-50 hover:bg-red-100 border border-red-200 rounded-lg transition-colors">Delete</button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="px-6 py-12 text-center text-sm text-gray-500">No categories yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
