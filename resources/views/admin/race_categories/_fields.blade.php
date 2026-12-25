{{-- $category is null when creating. --}}
<div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    {{-- Name --}}
    <div class="sm:col-span-2">
        <label for="name" class="block text-sm font-medium text-gray-700 mb-1.5">
            Category Name <span class="text-red-500">*</span>
        </label>
        <input type="text" id="name" name="name"
               value="{{ old('name', $category?->name) }}" required
               placeholder="e.g. 100km Ultra"
               class="w-full rounded-lg border {{ $errors->has('name') ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent" />
        @error('name')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    {{-- Distance --}}
    <div>
        <label for="distance_km" class="block text-sm font-medium text-gray-700 mb-1.5">
            Distance (km) <span class="text-red-500">*</span>
        </label>
        <input type="text" id="distance_km" name="distance_km"
               value="{{ old('distance_km', $category?->distance_km) }}" required
               placeholder="e.g. 100"
               class="w-full rounded-lg border {{ $errors->has('distance_km') ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent" />
        @error('distance_km')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    {{-- Elevation --}}
    <div>
        <label for="elevation_m" class="block text-sm font-medium text-gray-700 mb-1.5">
            Elevation Gain (m)
        </label>
        <input type="text" id="elevation_m" name="elevation_m"
               value="{{ old('elevation_m', $category?->elevation_m) }}"
               placeholder="e.g. 4500"
               class="w-full rounded-lg border {{ $errors->has('elevation_m') ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent" />
        @error('elevation_m')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    {{-- Max Slots --}}
    <div>
        <label for="max_slots" class="block text-sm font-medium text-gray-700 mb-1.5">
            Max Slots <span class="text-red-500">*</span>
        </label>
        <input type="number" id="max_slots" name="max_slots"
               value="{{ old('max_slots', $category?->max_slots) }}" required min="1"
               placeholder="e.g. 300"
               class="w-full rounded-lg border {{ $errors->has('max_slots') ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent" />
        @error('max_slots')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    {{-- Bib Start Number --}}
    <div>
        <label for="bib_start_number" class="block text-sm font-medium text-gray-700 mb-1.5">
            Bib Start Number <span class="text-red-500">*</span>
        </label>
        <input type="number" id="bib_start_number" name="bib_start_number"
               value="{{ old('bib_start_number', $category?->bib_start_number) }}" required min="1"
               placeholder="e.g. 1001"
               class="w-full rounded-lg border {{ $errors->has('bib_start_number') ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent" />
        <p class="text-xs text-gray-400 mt-1">First bib number assigned in this category.</p>
        @error('bib_start_number')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    @include('admin.race_categories._fees')

    {{-- Description --}}
    <div class="sm:col-span-2">
        <label for="description" class="block text-sm font-medium text-gray-700 mb-1.5">Description</label>
        <textarea id="description" name="description" rows="3"
                  placeholder="Optional description shown on the registration form..."
                  class="w-full rounded-lg border {{ $errors->has('description') ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent resize-none">{{ old('description', $category?->description) }}</textarea>
        @error('description')
            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
        @enderror
    </div>

    {{-- Active toggle --}}
    <div class="sm:col-span-2">
        <label class="flex items-center gap-3 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1"
                   {{ old('is_active', $category->is_active ?? true) ? 'checked' : '' }}
                   class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            <div>
                <span class="text-sm font-medium text-gray-700">Active</span>
                <p class="text-xs text-gray-400">Visible and open for registration.</p>
            </div>
        </label>
    </div>

    {{-- Free race kits --}}
    <div class="sm:col-span-2">
        <label class="flex items-center gap-3 cursor-pointer">
            <input type="hidden" name="free_kit" value="0">
            <input type="checkbox" name="free_kit" value="1" @checked(old('free_kit', $category->free_kit ?? false))
                class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            <div>
                <span class="text-sm font-medium text-gray-700">A free race kit covers this category</span>
                <p class="text-xs text-gray-500">Volunteers who earned a free race kit can enter without paying.</p>
            </div>
        </label>
    </div>
</div>
