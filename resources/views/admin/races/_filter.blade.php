{{-- Race dropdown for a list's filter form. $race is the one showing, null for all. --}}
<div class="flex-1 min-w-40">
    <label for="race-filter" class="block text-xs font-medium text-gray-500 mb-1.5">Race</label>
    {{-- Categories belong to one race, so changing the race drops the picked category. --}}
    <select id="race-filter" name="race" onchange="this.form.category && (this.form.category.value = ''); this.form.submit()"
        class="w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 pl-3 pr-10 py-2 truncate focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
        <option value="all">All races</option>
        @foreach($races as $option)
        <option value="{{ $option->id }}" @selected($race?->is($option))>{{ $option->name }} ({{ $option->starts_on->year }})</option>
        @endforeach
    </select>
</div>
