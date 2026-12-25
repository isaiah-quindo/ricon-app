@extends('layouts.admin')
@section('title', $race->name . ' Volunteers')

@section('content')
@include('admin.races._header', ['tab' => 'volunteers'])

@php
$gray = 'px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors';
$input = 'w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 pl-3 pr-8 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent';
$head = 'px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap';
$isOpen = $race->isVolunteeringOpen();
$raceEnd = $race->ends_on ?? $race->starts_on;
$recording = $race->canRecordHours();
// Roles can still change until the race's last day. After that, what they wanted makes room for what they did.
$planning = $race->lastDay()->toDateString() > now(\App\Models\Race::TIMEZONE)->toDateString();
$columns = ['Volunteer', ...($recording ? ['Hours worked'] : []), ...($planning ? ['Would like', 'Can help'] : []), 'Status', 'Role and times'];
$filtering = request()->anyFilled(['search', 'status', 'role', 'day', 'works']);
$badges = ['offered' => 'bg-amber-50 text-amber-800', 'assigned' => 'bg-green-50 text-green-800', 'waitlisted' => 'bg-indigo-50 text-indigo-700', 'withdrawn' => 'bg-gray-100 text-gray-600'];
@endphp

@if($roles->isEmpty() && ! $recording)
<div class="bg-white rounded-xl border border-gray-200 p-10 text-center">
    <h2 class="text-base font-semibold text-gray-900">What help does this race need?</h2>
    <p class="text-sm text-gray-600 mt-1 mb-5">Choose the roles and days first. Then volunteers can apply.</p>
    <a href="{{ route('admin.races.volunteers.setup', $race) }}" class="inline-block px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Choose Roles and Days</a>
</div>
@else

@if($roles->isNotEmpty())
<section class="bg-white rounded-xl border border-gray-200 p-5 mb-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-base font-semibold text-gray-900">Volunteering is {{ $isOpen ? 'open' : 'closed' }}</h2>
            <p class="text-sm text-gray-600 mt-0.5">Help needed {{ $race->volunteers_from->format('M j') }} to {{ $race->volunteers_until->format('M j, Y') }}. {{ $isOpen ? 'It closes by itself after the last day.' : 'Volunteers can’t apply right now.' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.races.volunteers.setup', $race) }}" class="{{ $gray }}">Edit Roles and Days</a>
            @if($isOpen)
            <a href="{{ route('admin.races.volunteers.invite', $race) }}" class="{{ $gray }}">Email Volunteers{{ $toInvite ? " ({$toInvite})" : '' }}</a>
            @endif
            <form method="POST" action="{{ route('admin.races.volunteers.toggle', $race) }}">
                @csrf
                @method('PATCH')
                <button name="open" value="{{ $isOpen ? 0 : 1 }}" class="{{ $isOpen ? $gray : 'px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors' }}">{{ $isOpen ? 'Close Volunteering' : 'Open Volunteering' }}</button>
            </form>
        </div>
    </div>

    @if($race->volunteers_until->lessThan($race->starts_on) || $race->volunteers_from->greaterThan($raceEnd))
    <p class="mt-4 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 text-sm text-amber-900">These days don't match the race dates ({{ $race->dateLabel() }}). Check them in Edit Roles and Days.</p>
    @endif

    <ul class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-3 mt-5">
        @foreach($roles as $role)
        @php
        $people = $assigned[$role->id] ?? 0;
        $needed = $role->pivot->needed;
        @endphp
        <li>
            <a href="{{ route('admin.races.volunteers.index', [$race, 'role' => $role->id]) }}" class="group block">
                <span class="flex justify-between gap-3 text-sm">
                    <span class="text-gray-700 group-hover:underline">{{ $role->name }}</span>
                    <span class="flex-shrink-0 {{ $people > $needed ? 'font-semibold text-amber-700' : 'text-gray-900' }}">{{ $people }} of {{ $needed }}</span>
                </span>
                <span class="block mt-1.5 h-1.5 bg-gray-100 rounded-full">
                    <span class="block h-1.5 rounded-full {{ $people > $needed ? 'bg-amber-500' : 'bg-green-500' }}" @style('width: ' . min(100, round($people / $needed * 100)) . '%')></span>
                </span>
            </a>
        </li>
        @endforeach
    </ul>
</section>

@endif

@if($recording)
<div class="flex flex-wrap items-center justify-between gap-3 mb-4 bg-white border border-gray-200 rounded-xl px-5 py-3.5">
    <p class="text-sm text-gray-900"><span>{{ $hoursMissing ? ($hoursMissing === 1 ? '1 person has' : "{$hoursMissing} people have") . ' no hours recorded yet.' : ($total ? 'Everyone has their hours recorded.' : 'Add the people who helped, then record their hours.') }}</span>
        <span class="block text-gray-600 mt-0.5">@if($race->credit_amount > 0){{ $race->credit_hours }} hours or more earns {{ \App\Services\VolunteerCredits::peso($race->credit_amount) }} credit. {{ $race->kit_hours }} hours or more earns a free race kit instead.@else{{ $race->kit_hours }} hours or more earns a free race kit.@endif <a href="{{ route('admin.volunteer-rewards.index') }}#race-{{ $race->id }}" class="font-medium text-indigo-600 hover:underline">Change rewards</a></span></p>
    <div class="flex flex-wrap gap-2">
        @if($toReward)<a href="{{ route('admin.races.volunteers.rewards', $race) }}" class="{{ $gray }}">Send Rewards Email ({{ $toReward }})</a>@endif
    </div>
</div>
@endif

@if($toEmail && $planning)
<div class="flex flex-wrap items-center justify-between gap-3 mb-4 bg-amber-50 border border-amber-200 rounded-xl px-5 py-3.5">
    <p class="text-sm text-amber-900">{{ $toEmail === 1 ? "1 person hasn't" : "{$toEmail} people haven't" }} been emailed their latest assignment.</p>
    <a href="{{ route('admin.races.volunteers.assignments', $race) }}" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Review and Send</a>
</div>
@endif

<form method="GET" action="{{ route('admin.races.volunteers.index', $race) }}" class="bg-white rounded-xl border border-gray-200 p-4 mb-4 flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-48">
        <label for="search" class="block text-xs font-medium text-gray-500 mb-1.5">Search</label>
        <input type="search" id="search" name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Name, email or ID" class="{{ $input }}">
    </div>
    @foreach([
        'status' => ['Status', 'All', collect(\App\Enums\RaceVolunteerStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])],
        'role' => ['Role', 'All roles', $roles->pluck('name', 'id')],
        'works' => ['Working on', 'Any day', $race->volunteerDays()->mapWithKeys(fn ($day) => [$day->toDateString() => $day->format('M j')])],
        'day' => ['Can help on', 'Any day', $race->volunteerDays()->mapWithKeys(fn ($day) => [$day->toDateString() => $day->format('M j')])],
    ] as $key => [$label, $all, $options])
    <div class="w-full sm:w-40">
        <label for="filter-{{ $key }}" class="block text-xs font-medium text-gray-500 mb-1.5">{{ $label }}</label>
        <select id="filter-{{ $key }}" name="{{ $key }}" class="{{ $input }}">
            <option value="">{{ $all }}</option>
            @foreach($options as $value => $text)
            <option value="{{ $value }}" @selected(request($key) === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
    </div>
    @endforeach
    <div class="flex items-center gap-2">
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Filter</button>
        @if($filtering)<a href="{{ route('admin.races.volunteers.index', $race) }}" class="{{ $gray }}">Clear</a>@endif
        <a href="{{ route('admin.races.volunteers.export', [$race, ...request()->query()]) }}" class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">Export CSV</a>
    </div>
</form>

<div class="flex items-center justify-between gap-4 mb-4 px-4">
    <span class="text-sm text-gray-900">{{ $volunteers->total() }} {{ Str::plural('person', $volunteers->total()) }}@if($filtering) ({{ $total }} total)@endif</span>
    <button type="button" onclick="document.getElementById('add-volunteer').showModal()" aria-haspopup="dialog" class="{{ $gray }}">Add Volunteer</button>
</div>
@foreach(array_unique([...$errors->get('role'), ...$errors->get('schedule')]) as $message)<p class="text-sm text-red-600 mb-4 px-4" role="alert">{{ $message }}</p>@endforeach

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-100">
        <thead class="bg-gray-50">
            <tr>
                @foreach($columns as $column)<th class="{{ $head }}">{{ $column }}</th>@endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
            @forelse($volunteers as $volunteer)
            @php
            $person = $volunteer->application;
            $isApproved = $person->status === \App\Enums\VolunteerApplicationStatus::Approved;
            $isWithdrawn = $volunteer->status === \App\Enums\RaceVolunteerStatus::Withdrawn;
            $runs = $running[strtolower($person->email)] ?? null;
            @endphp
            <tr id="v-{{ $volunteer->id }}" class="align-top target:bg-indigo-50 scroll-mt-24">
                <td class="px-5 py-4 min-w-52">
                    <a href="{{ route('admin.volunteer-applications.show', $person) }}" class="font-semibold text-gray-900 hover:text-indigo-600 hover:underline">{{ $person->full_name }}</a>
                    @if($person->volunteer_code)<p class="text-xs font-medium text-gray-700 mt-0.5">{{ $person->volunteer_code }}</p>@endif
                    <p class="text-xs text-gray-500 mt-0.5">{{ $person->email }}</p>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $person->mobile_number }}{{ $person->shirt_size ? ", shirt {$person->shirt_size}" : '' }}</p>
                    @if($runs)<p class="mt-1.5 text-xs font-medium text-amber-700">Also running {{ $runs }}</p>@endif
                    @unless($isApproved)<p class="mt-1.5 text-xs font-medium text-red-600">No longer an approved volunteer</p>@endunless
                </td>
                @if($recording)
                <td class="px-5 py-4 min-w-56">@if($isWithdrawn)<span class="text-gray-500">Withdrew</span>@else @include('admin.race_volunteers._hours_cell') @endif</td>
                @endif
                @if($planning)
                <td class="px-5 py-4 min-w-40">
                    {{ $volunteer->preferredRoles->pluck('name')->implode(', ') ?: 'Not given' }}
                    @if($volunteer->note)<p class="mt-1.5 text-xs text-gray-600 whitespace-pre-line break-words">“{{ $volunteer->note }}”</p>@endif
                </td>
                <td class="px-5 py-4 min-w-48 text-xs leading-5">
                    @forelse($volunteer->availabilityLines() as $line)<span class="block">{{ $line }}</span>@empty Not given @endforelse
                </td>
                @endif
                <td class="px-5 py-4 whitespace-nowrap">
                    @if($volunteer->hours !== null)
                    <span class="inline-block px-2.5 py-1 text-xs font-medium rounded-full {{ $volunteer->hours > 0 ? $badges['assigned'] : $badges['withdrawn'] }}">{{ $volunteer->hours > 0 ? 'Worked' : "Didn't show up" }}</span>
                    @else
                    <span class="inline-block px-2.5 py-1 text-xs font-medium rounded-full {{ $badges[$volunteer->status->value] }}">{{ $volunteer->status->label() }}</span>
                    @endif
                    @if($volunteer->needsRewardEmail())<span class="block mt-1.5 text-xs text-amber-700">Rewards email not sent yet</span>
                    @elseif($volunteer->emailed_hours !== null)<span class="block mt-1.5 text-xs text-gray-500">Rewards email sent</span>@endif
                    @if($planning && $volunteer->needsEmail())
                    <span class="block mt-1.5 text-xs text-amber-700">Email not sent yet</span>
                    @elseif($planning && $volunteer->emailed_at && ! $isWithdrawn)
                    <span class="block mt-1.5 text-xs text-gray-500">Told {{ $volunteer->emailed_at->timezone(\App\Models\Race::TIMEZONE)->format('M j') }}</span>
                    @endif
                </td>
                <td class="px-5 py-4 min-w-52">
                    @if($isWithdrawn || ! $isApproved)
                    <span class="text-gray-500">{{ $volunteer->role ? 'Was ' . $volunteer->role->name : 'None' }}</span>
                    @else
                    @if($volunteer->role)
                    <p class="font-medium text-gray-900">{{ $volunteer->role->name }}</p>
                    <p class="mt-1 text-xs leading-5">@forelse($volunteer->scheduleLines() as $line)<span class="block">{{ $line }}</span>@empty<span class="font-medium text-amber-700">No times yet</span>@endforelse</p>
                    @endif
                    @if($roles->isEmpty())<span class="text-gray-500">None</span>@endif
                    @if($roles->isNotEmpty())
                    <button type="button" aria-haspopup="dialog" aria-label="{{ $volunteer->role ? 'Change assignment for' : 'Assign' }} {{ $person->full_name }}"
                        data-assign="{{ json_encode([
                            'url' => route('admin.races.volunteers.update', [$race, $volunteer]), 'name' => $person->full_name, 'emailed' => (bool) $volunteer->emailed_at,
                            'role' => $volunteer->status === \App\Enums\RaceVolunteerStatus::Waitlisted ? 'waitlist' : (string) $volunteer->volunteer_role_id,
                            'schedule' => $volunteer->slotKeys('schedule'), 'free' => $volunteer->slotKeys('availability'),
                        ]) }}"
                        class="{{ $volunteer->role ? 'mt-2' : '' }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 px-3 py-1.5 text-xs font-medium rounded-lg shadow-sm transition-colors">{{ $volunteer->role ? 'Change' : 'Assign' }}</button>
                    @endif
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="{{ count($columns) }}" class="px-5 py-12 text-center text-gray-500">{{ $total ? 'Nobody matches these filters.' : 'Nobody has applied yet.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
    @if($volunteers->hasPages())
    <div class="px-5 py-4 border-t border-gray-100">{{ $volunteers->links() }}</div>
    @endif
</div>

<dialog id="add-volunteer" aria-labelledby="add-title" onclick="event.target === this && this.close()" class="w-[calc(100%-2rem)] max-w-md rounded-xl shadow-xl backdrop:bg-gray-900/50">
    <form method="POST" action="{{ route('admin.races.volunteers.store', $race) }}" class="p-6">
        @csrf
        <h2 id="add-title" class="text-base font-semibold text-gray-900">Add a volunteer</h2>
        <p class="text-sm text-gray-600 mt-1 mb-5">For someone who asked you directly. {{ $roles->isNotEmpty() ? "You'll choose their role and times next. " : '' }}This sends no email.</p>
        @if($addable->isEmpty())
        <p class="text-sm text-gray-700">Every approved volunteer is already on the list.</p>
        @else
        <label for="add-person" class="block text-xs font-medium text-gray-500 mb-1.5">Approved volunteer</label>
        <select id="add-person" name="volunteer" required class="{{ $input }} mb-4">
            <option value="">Choose a person</option>
            @foreach($addable as $person)<option value="{{ $person->id }}" @selected(old('volunteer') === $person->id)>{{ $person->full_name }} ({{ $person->email }})</option>@endforeach
        </select>
        @error('volunteer')<p class="text-sm text-red-600 -mt-2 mb-4" role="alert">{{ $message }}</p>@enderror
        @endif
        <div class="flex justify-end gap-2 mt-6">
            <button type="button" onclick="this.closest('dialog').close()" class="{{ $gray }}">Cancel</button>
            @if($addable->isNotEmpty())<button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Add</button>@endif
        </div>
    </form>
</dialog>
@includeWhen($roles->isNotEmpty(), 'admin.race_volunteers._assign_dialog')
@error('volunteer')
@push('scripts')<script>document.getElementById('add-volunteer').showModal();</script>@endpush
@enderror
@endif
@endsection
