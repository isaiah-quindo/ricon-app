@extends('layouts.admin')
@section('title', 'New Race')

@section('content')
<a href="{{ route('admin.races.index') }}" class="flex w-fit items-center gap-1.5 mb-6 text-sm text-gray-500 hover:text-gray-700 transition-colors"><x-heroicon-o-chevron-left class="w-4 h-4 stroke-2" /> Back to races</a>

@include('admin.races._form', ['action' => route('admin.races.store'), 'cancel' => route('admin.races.index'), 'button' => 'Create Race'])
@endsection
