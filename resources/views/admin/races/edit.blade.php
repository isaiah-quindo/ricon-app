@extends('layouts.admin')
@section('title', 'Edit Race')

@section('content')
<a href="{{ route('admin.races.show', $race) }}" class="flex w-fit items-center gap-1.5 mb-6 text-sm text-gray-500 hover:text-gray-700 transition-colors"><x-heroicon-o-chevron-left class="w-4 h-4 stroke-2" /> Back to race</a>

@include('admin.races._form', ['action' => route('admin.races.update', $race), 'cancel' => route('admin.races.show', $race), 'button' => 'Save Changes'])
@endsection
