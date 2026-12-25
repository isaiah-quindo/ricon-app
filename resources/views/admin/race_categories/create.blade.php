@extends('layouts.admin')
@section('title', 'New Race Category')

@section('content')

<a href="{{ route('admin.races.categories.index', $race) }}" class="flex w-fit items-center gap-1.5 mb-6 text-sm text-gray-500 hover:text-gray-700 transition-colors"><x-heroicon-o-chevron-left class="w-4 h-4 stroke-2" /> Back to categories</a>

<div class="max-w-2xl bg-white rounded-xl border border-gray-200 p-6">
    <h2 class="text-base font-semibold text-gray-800 mb-6">New category for {{ $race->name }}</h2>

    <form method="POST" action="{{ route('admin.races.categories.store', $race) }}" class="space-y-5">
        @csrf
        @include('admin.race_categories._fields', ['category' => null])

        <div class="flex items-center gap-3 pt-5 border-t border-gray-100">
            <button type="submit" class="px-5 py-2.5 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Create Category</button>
            <a href="{{ route('admin.races.categories.index', $race) }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Cancel</a>
        </div>
    </form>
</div>

@endsection
