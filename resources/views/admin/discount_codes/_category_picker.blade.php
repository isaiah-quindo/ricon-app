{{--
    Which entries a code covers: a race first, then its categories.
    "All races" covers every category, including ones added later.

    $categories — options to offer, with their race
    $race       — 'all', a race id, or null
    $selected   — array of currently selected category ids
--}}
@php
$byRace   = $categories->groupBy('race_id');
$race     = old('race', $race ?? ($byRace->count() === 1 ? $byRace->keys()->first() : ''));
$selected = collect(old('race_category_ids', old('race') ? [] : ($selected ?? [])))->map(fn ($id) => (string) $id)->all();
@endphp

<div class="sm:col-span-2 space-y-5"
     x-data="{
        race: @js((string) $race),
        ids: @js($selected),
        options: @js($byRace->map->pluck('id')),
        get inRace() { return this.options[this.race] ?? [] },
        get ticked() { return this.inRace.filter(id => this.ids.includes(id)).length },
        get all() { return this.ticked === this.inRace.length },
        toggleAll() { this.ids = this.all ? [] : [...this.inRace] },
     }">
    <div>
        <label for="race" class="block text-sm font-medium text-gray-700 mb-1.5">Race <span class="text-red-500">*</span></label>
        <select id="race" name="race" x-model="race" required
            class="w-full rounded-lg border {{ $errors->has('race') ? 'border-red-400' : 'border-gray-200' }} text-sm pl-3.5 pr-10 py-2.5 truncate focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
            <option value="">Choose a race</option>
            <option value="all" @selected($race === 'all')>All races</option>
            @foreach($byRace as $raceId => $raceCategories)
            <option value="{{ $raceId }}" @selected($race === $raceId)>{{ $raceCategories->first()->race->name }} ({{ $raceCategories->first()->race->starts_on->year }})</option>
            @endforeach
        </select>
        <p x-show="race === 'all'" x-cloak class="text-xs text-gray-500 mt-1.5">Works for every category in every race, including ones you add later.</p>
        @error('race')
        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div x-show="inRace.length" x-cloak>
        <div class="flex items-center justify-between mb-1.5">
            <p class="block text-sm font-medium text-gray-700">Race Categories <span class="text-red-500">*</span></p>
            <button type="button" @click="toggleAll()"
                class="text-xs text-indigo-600 hover:text-indigo-700 font-medium"
                x-text="all ? 'Clear all' : 'Select all'">Select all</button>
        </div>

        <div class="rounded-lg border {{ $errors->has('race_category_ids*') ? 'border-red-400' : 'border-gray-200' }} p-3">
            @foreach($byRace as $raceId => $raceCategories)
            {{-- A disabled fieldset is not submitted, so ticks in another race are ignored. --}}
            <fieldset x-show="race === @js($raceId)" :disabled="race !== @js($raceId)" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach($raceCategories as $cat)
                <label class="flex items-center gap-2.5 cursor-pointer rounded-lg px-2 py-1.5 hover:bg-gray-50">
                    <input type="checkbox" name="race_category_ids[]" value="{{ $cat->id }}"
                        x-model="ids"
                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span class="text-sm text-gray-800">
                        {{ $cat->name }}
                        <span class="text-gray-500">₱{{ number_format($cat->price, 2) }}</span>
                        @unless($cat->is_active)
                        <span class="text-xs text-amber-600">(inactive)</span>
                        @endunless
                    </span>
                </label>
                @endforeach
            </fieldset>
            @endforeach
        </div>

        <p class="text-xs text-gray-500 mt-1.5"><span x-text="ticked"></span> of <span x-text="inRace.length"></span> selected</p>

        @error('race_category_ids*')
        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>
</div>
