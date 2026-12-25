@extends('layouts.admin')
@section('title', $race->name)

@section('content')
@include('admin.races._header', ['tab' => 'overview'])

@php($list = fn (array $query = []) => route('admin.races.registrations', [$race, ...$query]))

<div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
    <x-stat-card label="Registrations" :value="number_format($stats['total'])" note="All entries" icon="users" :href="$list()" />
    <x-stat-card label="Pending" :value="number_format($stats['pending'])" note="Awaiting review" icon="clock" color="text-amber-600 bg-amber-50" :href="$list(['status' => 'payment_submitted'])" />
    <x-stat-card label="Approved" :value="number_format($stats['approved'])" note="Confirmed runners" icon="check-circle" color="text-green-600 bg-green-50" :href="$list(['status' => 'approved'])" />
    <x-stat-card label="Rejected" :value="number_format($stats['rejected'])" note="Not approved" icon="x-circle" color="text-red-600 bg-red-50" :href="$list(['status' => 'rejected'])" />
    <x-stat-card label="Slots Taken" :value="number_format($categories->sum('taken_slots'))" :note="'Of ' . number_format($categories->sum('max_slots')) . ' in all categories'" icon="ticket" :href="route('admin.races.categories.index', $race)" />
    <x-stat-card label="Revenue" :value="'₱' . number_format($stats['revenue'])" note="From approved registrations" icon="banknotes" color="text-emerald-600 bg-emerald-50" />
</div>

@if($categories->isNotEmpty())
@include('admin.races._category_breakdown')
@else
<form method="POST" action="{{ route('admin.races.destroy', $race) }}" class="mt-6" data-confirm="Delete {{ $race->name }}?"
    data-confirm-message="This cannot be undone."
    data-confirm-label="Delete Race"
    data-confirm-tone="red">
    @csrf
    @method('DELETE')
    <button type="submit" class="text-sm font-medium text-red-600 hover:underline">Delete race</button>
</form>
@endif

@endsection
