@extends('layouts.admin')
@section('title', $race->name . ' Volunteer Roles')

@section('content')
@include('admin.races._header', ['tab' => 'volunteers'])

<form id="setup-form" method="POST" action="{{ route('admin.races.volunteers.setup.update', $race) }}" class="max-w-4xl space-y-6">
    @csrf
    @method('PUT')

    <section class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="text-base font-semibold text-gray-800 mb-1">Days needed</h2>
        <p class="text-sm text-gray-500 mb-5">Include setup days before the race. Volunteers choose which of these days they can help.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            @include('admin.races._field', ['name' => 'volunteers_from', 'label' => 'First day', 'type' => 'date', 'value' => $from->toDateString(), 'required' => true])
            @include('admin.races._field', ['name' => 'volunteers_until', 'label' => 'Last day', 'type' => 'date', 'value' => $until->toDateString(), 'required' => true])
        </div>
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-4 sm:p-6">
        <div class="flex items-start justify-between gap-3">
            <h2 class="text-base font-semibold text-gray-800 mb-1">Roles needed</h2>
            <button type="button" onclick="editRole()" class="flex-shrink-0 px-3 py-1.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Add Role</button>
        </div>
        <p class="text-sm text-gray-500 mb-5">Enter how many people you need. Volunteers only see the roles with a number.</p>
        @error('needed')<p class="text-sm text-red-600 mb-4" role="alert">{{ $message }}</p>@enderror

        <div class="border border-gray-200 rounded-lg overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <tr>
                        <th scope="col" class="px-2 sm:px-4 py-3">Role</th>
                        <th scope="col" class="hidden sm:table-cell px-2 sm:px-4 py-3">What they do</th>
                        <th scope="col" class="px-2 sm:px-4 py-3">People</th>
                        <th scope="col" class="px-2 sm:px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                @foreach(config('volunteer.role_categories') as $category => $label)
                <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                    <tr class="bg-gray-50/60">
                        <th scope="rowgroup" colspan="4" class="px-2 sm:px-4 py-2 font-semibold text-gray-700">{{ $label }}</th>
                    </tr>
                    @forelse($roles[$category] ?? [] as $role)
                    <tr class="align-top">
                        <td class="px-2 sm:px-4 py-3 font-medium text-gray-900 break-words"><label for="needed-{{ $role->id }}">{{ $role->name }}</label></td>
                        <td class="hidden sm:table-cell px-2 sm:px-4 py-3 text-gray-500">{{ $role->description }}</td>
                        <td class="px-2 sm:px-4 py-2">
                            <input type="number" min="0" max="999" id="needed-{{ $role->id }}" name="needed[{{ $role->id }}]" value="{{ old("needed.{$role->id}", $needed[$role->id] ?? '') }}"
                                class="w-16 sm:w-20 rounded-lg border {{ $errors->has("needed.{$role->id}") ? 'border-red-400' : 'border-gray-200' }} text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                        </td>
                        <td class="px-2 sm:px-4 py-2.5 text-right">
                            @if($role->is_active)
                            <button type="button" onclick="editRole({{ Js::from($role->only('id', 'name', 'category', 'description')) }})" aria-label="Edit {{ $role->name }}"
                                class="px-3 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">Edit</button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-2 sm:px-4 py-3 text-gray-500">No roles yet.</td></tr>
                    @endforelse
                </tbody>
                @endforeach
            </table>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="px-5 py-2.5 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save</button>
        <a href="{{ route('admin.races.volunteers.index', $race) }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Cancel</a>
    </div>
</form>

@include('admin.race_volunteers._role_dialog')
@endsection
