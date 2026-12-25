{{-- Search, the filters window and a tag for each filter in use. Needs $listUrl from the page. --}}
@php
$filters = [
    'category' => ['Category', 'All categories', $categories->mapWithKeys(fn ($c) => [$c->id => ($race ? '' : $c->race->name . ': ') . $c->name])->all()],
    'status' => ['Status', 'All statuses', ['pending' => 'Pending', 'payment_submitted' => 'Payment Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected']],
    'sex' => ['Sex', 'All', ['male' => 'Male', 'female' => 'Female']],
    'shirt_size' => ['Shirt size', 'All sizes', array_combine($sizes = ['XS', 'S', 'M', 'L', 'XL', '2XL'], $sizes)],
    'age_group' => ['Age group', 'All ages', ['under20' => 'Under 20', '20-29' => '20 to 29', '30-39' => '30 to 39', '40-49' => '40 to 49', '50plus' => '50 and over']],
    'group' => ['Group', 'Everyone', ['any' => 'Group registrations only']],
];

// A link from a runner's group badge filters by that group's reference code.
if (is_string(request('group')) && request('group') !== '' && request('group') !== 'any') {
    $filters['group'][2][request('group')] = request('group');
}

$search = is_string(request()->query('search')) ? trim(request()->query('search')) : '';
$active = array_filter(array_map(fn ($key) => $filters[$key][2][(string) request()->str($key)] ?? null, array_combine(array_keys($filters), array_keys($filters))));
$keepRace = $inRace ? [] : ['race' => $race?->id ?? 'all'];
$without = fn (string $key) => $listUrl([...\Illuminate\Support\Arr::except(request()->query(), [$key, 'page']), ...$keepRace]);
@endphp

<form method="GET" action="{{ $listUrl() }}" class="bg-white rounded-xl border border-gray-200 p-4 mb-4">
    <div class="flex flex-wrap items-end gap-3">
        @includeUnless($inRace, 'admin.races._filter')

        <div class="flex-1 basis-64">
            <label for="search" class="block text-xs font-medium text-gray-500 mb-1.5">Search</label>
            <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Name, email or bib number"
                class="w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Search</button>
            <button type="button" onclick="document.getElementById('filters').showModal()" aria-haspopup="dialog"
                class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <x-heroicon-o-adjustments-horizontal class="w-5 h-5 -my-0.5" /> Filters
                @if($active)
                <span class="px-1.5 bg-indigo-600 text-white text-xs font-semibold leading-5 rounded-full">{{ count($active) }}</span>
                @endif
            </button>
            <a href="{{ route('admin.registrations.export', [...request()->query(), ...($inRace ? ['race' => $race->id] : $keepRace)]) }}"
                class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">Export CSV</a>
        </div>
    </div>

    @if($active || $search !== '')
    <div class="flex flex-wrap items-center gap-2 mt-4">
        @foreach([...($search !== '' ? ['search' => "“{$search}”"] : []), ...$active] as $key => $label)
        <a href="{{ $without($key) }}" aria-label="Remove {{ $filters[$key][0] ?? 'Search' }}: {{ $label }}"
            class="inline-flex items-center gap-1.5 pl-3 pr-2 py-1 bg-indigo-50 text-indigo-700 text-xs font-medium rounded-full hover:bg-indigo-100 transition-colors">
            {{ $filters[$key][0] ?? 'Search' }}: {{ $label }} <x-heroicon-o-x-mark class="w-3.5 h-3.5 stroke-2" />
        </a>
        @endforeach
        <a href="{{ $listUrl($keepRace) }}" class="px-2 py-1 text-xs font-medium text-gray-600 hover:text-gray-900 hover:underline">Clear all</a>
    </div>
    @endif

    {{-- Inside the form, so the search and the filters are sent together. Closing without applying undoes the changes. --}}
    <dialog id="filters" aria-labelledby="filters-title"
        onclick="event.target === this && this.close()"
        onclose="this.querySelectorAll('option').forEach((option) => option.selected = option.defaultSelected)"
        class="w-[calc(100%-2rem)] max-w-lg rounded-xl shadow-xl backdrop:bg-gray-900/50">
        <div class="p-6">
            <div class="flex items-center justify-between mb-5">
                <h2 id="filters-title" class="text-base font-semibold text-gray-900">Filters</h2>
                <button type="button" onclick="this.closest('dialog').close()" aria-label="Close" class="-mr-2 p-2 rounded-lg text-gray-500 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                    <x-heroicon-o-x-mark class="w-5 h-5" />
                </button>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                @foreach($filters as $key => [$label, $all, $options])
                <div>
                    <label for="filter-{{ $key }}" class="block text-xs font-medium text-gray-500 mb-1.5">{{ $label }}</label>
                    <select id="filter-{{ $key }}" name="{{ $key }}"
                        class="w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 pl-3 pr-8 py-2 truncate focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                        <option value="" @selected(! isset($active[$key]))>{{ $all }}</option>
                        @foreach($options as $value => $text)
                        <option value="{{ $value }}" @selected(isset($active[$key]) && request($key) === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                @endforeach
            </div>
            <div class="flex justify-end gap-2 mt-6">
                <button type="button" onclick="this.closest('dialog').close()" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Cancel</button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Apply Filters</button>
            </div>
        </div>
    </dialog>
</form>
