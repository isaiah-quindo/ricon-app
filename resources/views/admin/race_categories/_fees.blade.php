{{-- Regular fee, any number of early birds, and a late fee. $category is null when creating. --}}
@php
$local = fn ($time) => $time?->timezone(\App\Models\Race::TIMEZONE)->format('Y-m-d\TH:i');
$input = fn (string $name) => 'w-full rounded-lg border text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent ' . ($errors->has($name) ? 'border-red-400' : 'border-gray-200');

// After an error, show what was typed, including when every early bird was removed.
$rows = session()->hasOldInput()
    ? collect(old('early_birds', []))->map(fn ($row) => ['price' => $row['price'] ?? '', 'ends_at' => $row['ends_at'] ?? ''])
    : ($category?->earlyBirds() ?? collect())->map(fn ($early) => ['price' => $early['price'], 'ends_at' => $local($early['ends_at'])]);
@endphp

<fieldset class="sm:col-span-2 border-t border-gray-100 pt-5 space-y-6">
    <legend class="sr-only">Fees</legend>
    <div>
        <h3 class="text-sm font-semibold text-gray-800">Fees</h3>
        <p class="text-xs text-gray-500 mt-0.5">All dates are in Philippine time. Discounts apply on top of whichever fee is active.</p>
    </div>

    {{-- Early birds --}}
    <div x-data="{ rows: @js($rows->values()), add() { this.rows.push({ price: '', ends_at: '' }) } }">
        <p class="text-sm font-medium text-gray-700 mb-1.5">Early Bird</p>
        <div class="space-y-2">
            <template x-for="(row, i) in rows" :key="i">
                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                    <input type="number" min="0" step="0.01" placeholder="Fee (₱)" x-model="row.price"
                        :name="`early_birds[${i}][price]`" :aria-label="`Early bird ${i + 1} fee`" class="{{ $input('') }} sm:w-36">
                    <span class="text-sm text-gray-500">until</span>
                    <input type="datetime-local" x-model="row.ends_at"
                        :name="`early_birds[${i}][ends_at]`" :aria-label="`Early bird ${i + 1} end date`" class="{{ $input('') }} flex-1 min-w-0">
                    <button type="button" @click="rows.splice(i, 1)" :aria-label="`Remove early bird ${i + 1}`"
                        class="p-2 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                        <x-heroicon-o-trash class="w-5 h-5" />
                    </button>
                </div>
            </template>
        </div>
        @foreach(collect($errors->get('early_birds*'))->flatten()->unique() as $message)
        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @endforeach
        <button type="button" @click="add()" class="inline-flex items-center gap-1 mt-2 text-sm font-medium text-indigo-600 hover:text-indigo-700">
            <x-heroicon-o-plus class="w-4 h-4" /> Add early bird
        </button>
    </div>

    {{-- Regular --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
            <label for="price" class="block text-sm font-medium text-gray-700 mb-1.5">Regular Fee (₱) <span class="text-red-500">*</span></label>
            <input type="number" id="price" name="price" value="{{ old('price', $category?->price) }}" required min="0" step="0.01" placeholder="0.00" class="{{ $input('price') }}">
            @error('price')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>

    {{-- Late --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
            <label for="late_price" class="block text-sm font-medium text-gray-700 mb-1.5">Late Fee (₱)</label>
            <input type="number" id="late_price" name="late_price" value="{{ old('late_price', $category?->late_price) }}" min="0" step="0.01" class="{{ $input('late_price') }}">
            <p class="text-xs text-gray-500 mt-1">Optional. The full fee, not an amount added to the regular one.</p>
            @error('late_price')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="late_starts_at" class="block text-sm font-medium text-gray-700 mb-1.5">Late Fee Starts</label>
            <input type="datetime-local" id="late_starts_at" name="late_starts_at" value="{{ old('late_starts_at', $local($category?->late_starts_at)) }}" class="{{ $input('late_starts_at') }}">
            <p class="text-xs text-gray-500 mt-1">Applies until the race's registration closes.</p>
            @error('late_starts_at')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>
</fieldset>
