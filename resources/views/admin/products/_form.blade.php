@php
$field = 'w-full rounded-lg border text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent';
$border = fn(string $name) => $errors->has($name) ? 'border-red-400' : 'border-gray-200';
$label = 'block text-sm font-medium text-gray-700 mb-1.5';

// Option rows for the editor. After a failed save the typed values come from old(),
// and the photo previews are looked up again by id.
$savedValues = $product->options?->flatMap->values->keyBy('id') ?? collect();
$optionRows = collect(old('options', $product->options?->map(fn($o) => [
    'id'      => $o->id,
    'name'    => $o->name,
    'display' => $o->display,
    'values'  => $o->values->map(fn($v) => ['id' => $v->id, 'label' => $v->label, 'hex' => $v->hex])->all(),
])->all() ?? []))->values()->map(function ($o, $i) use ($savedValues) {
    $values = collect($o['values'] ?? [])->values()->map(fn($v, $j) => [
        'key'   => 'v' . $j,
        'id'    => $v['id'] ?? null,
        'label' => $v['label'] ?? '',
        'hex'   => $v['hex'] ?? '#888888',
        'front' => isset($v['id']) ? $savedValues[$v['id']]?->front_url : null,
        'back'  => isset($v['id']) ? $savedValues[$v['id']]?->back_url : null,
    ]);

    return [
        'key'     => 'o' . $i,
        'id'      => $o['id'] ?? null,
        'name'    => $o['name'] ?? '',
        'display' => $o['display'] ?? 'buttons',
        'photos'  => $values->contains(fn($v) => $v['front'] || $v['back']),
        'next'    => $values->count(),
        'values'  => $values->all(),
    ];
});

$specsText = old('specs_text', collect($product->specs ?? [])->map(fn($v, $k) => "{$k}: {$v}")->implode("\n"));
@endphp

<div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    <div class="sm:col-span-2">
        <label for="name" class="{{ $label }}">Name <span class="text-red-500">*</span></label>
        <input type="text" id="name" name="name" value="{{ old('name', $product->name) }}" required class="{{ $field }} {{ $border('name') }}">
        @error('name') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="slug" class="{{ $label }}">URL slug</label>
        <input type="text" id="slug" name="slug" value="{{ old('slug', $product->slug) }}" placeholder="Generated from the name" class="{{ $field }} {{ $border('slug') }}">
        <p class="text-xs text-gray-400 mt-1">Used as the section link, e.g. /shop#trail-cap</p>
        @error('slug') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="eyebrow" class="{{ $label }}">Eyebrow</label>
        <input type="text" id="eyebrow" name="eyebrow" value="{{ old('eyebrow', $product->eyebrow) }}" placeholder="e.g. New Drop" class="{{ $field }} {{ $border('eyebrow') }}">
        @error('eyebrow') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="price" class="{{ $label }}">Price (₱) <span class="text-red-500">*</span></label>
        <input type="number" id="price" name="price" value="{{ old('price', $product->price) }}" required min="0" step="0.01" class="{{ $field }} {{ $border('price') }}">
        @error('price') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="compare_at_price" class="{{ $label }}">Struck-through price (₱)</label>
        <input type="number" id="compare_at_price" name="compare_at_price" value="{{ old('compare_at_price', $product->compare_at_price) }}" min="0" step="0.01" class="{{ $field }} {{ $border('compare_at_price') }}">
        @error('compare_at_price') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="usd_price" class="{{ $label }}">Approx. USD</label>
        <input type="number" id="usd_price" name="usd_price" value="{{ old('usd_price', $product->usd_price) }}" min="0" class="{{ $field }} {{ $border('usd_price') }}">
        @error('usd_price') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="sort_order" class="{{ $label }}">Display order</label>
        <input type="number" id="sort_order" name="sort_order" value="{{ old('sort_order', $product->sort_order ?? 0) }}" min="0" class="{{ $field }} {{ $border('sort_order') }}">
        <p class="text-xs text-gray-400 mt-1">Lower shows first on /shop.</p>
    </div>

    <div class="sm:col-span-2">
        <label for="intro" class="{{ $label }}">Section intro</label>
        <textarea id="intro" name="intro" rows="2" class="{{ $field }} {{ $border('intro') }} resize-none">{{ old('intro', $product->intro) }}</textarea>
    </div>

    <div class="sm:col-span-2">
        <label for="description" class="{{ $label }}">Description</label>
        <textarea id="description" name="description" rows="3" class="{{ $field }} {{ $border('description') }} resize-none">{{ old('description', $product->description) }}</textarea>
    </div>

    <div>
        <label for="specs_text" class="{{ $label }}">Specs</label>
        <textarea id="specs_text" name="specs_text" rows="4" placeholder="Fit: Classic unisex fit&#10;Fabric: 100% cotton" class="{{ $field }} {{ $border('specs_text') }} resize-none font-mono text-xs">{{ $specsText }}</textarea>
        <p class="text-xs text-gray-400 mt-1">One per line, as <span class="font-mono">Label: value</span></p>
    </div>

    <div>
        <p class="{{ $label }}">Product photos</p>
        <div class="space-y-3">
            @foreach(['image' => 'Photo', 'image_back' => 'Back photo (optional)'] as $name => $text)
            @php $url = $name === 'image' ? $product->image_url : $product->image_back_url; @endphp
            <div class="flex items-center gap-3">
                @if($url)
                <img src="{{ $url }}" alt="" class="w-14 h-14 rounded bg-gray-100 object-contain border border-gray-200">
                @endif
                <div class="flex-1">
                    <label for="{{ $name }}" class="block text-xs font-medium text-gray-500 mb-1">{{ $text }} @if($url)<span class="text-gray-400">(upload to replace)</span>@endif</label>
                    <input type="file" id="{{ $name }}" name="{{ $name }}" accept="image/png,image/jpeg,image/webp" class="text-xs text-gray-600">
                    @if($url)
                    <label class="flex items-center gap-1.5 text-xs text-gray-500 mt-1">
                        <input type="checkbox" name="remove_{{ $name }}" value="1" class="rounded border-gray-300"> Remove
                    </label>
                    @endif
                    @error($name) <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
            @endforeach
        </div>
        <p class="text-xs text-gray-400 mt-2">All a single item needs. For products with options, these show when the picked options have no photos of their own. Square PNG works best.</p>
    </div>

    <div class="sm:col-span-2">
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            Show on the public shop
        </label>
    </div>
</div>

{{-- Options --}}
<div class="mt-8" x-data="productOptions(@js($optionRows))">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
        <div class="max-w-md">
            <h3 class="text-sm font-semibold text-gray-800">Options</h3>
            <p class="text-xs text-gray-400">
                What the buyer chooses, such as Color, Size or Distance. Every combination gets its own stock.
                Leave empty for a single item with nothing to choose: it only needs the product photos above. Removing an option or value deletes its stock.
            </p>
        </div>
        <div class="flex flex-wrap gap-2" x-show="options.length < 4">
            <button type="button" @click="add('Color')" class="px-3 py-1.5 text-xs font-medium text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors">+ Color</button>
            <button type="button" @click="add('Size')" class="px-3 py-1.5 text-xs font-medium text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors">+ Size</button>
            <button type="button" @click="add('')" class="px-3 py-1.5 text-xs font-medium text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors">+ Custom Option</button>
        </div>
    </div>

    @if($errors->has('options') || $errors->has('options.*'))
    <div class="mb-3 text-xs text-red-500">
        @foreach(collect($errors->get('options'))->merge(collect($errors->get('options.*'))->flatten())->unique() as $message)
        <p>{{ $message }}</p>
        @endforeach
    </div>
    @endif

    <p x-show="options.length === 0" class="border border-dashed border-gray-200 rounded-lg px-4 py-6 text-center text-xs text-gray-400">
        No options. This product is sold as a single item with one stock count.
    </p>

    <div class="space-y-4">
        <template x-for="(option, o) in options" :key="option.key">
            <div class="border border-gray-200 rounded-lg p-4">
                <input type="hidden" :name="field(option, 'id')" :value="option.id" :disabled="!option.id">

                <div class="flex flex-wrap items-end gap-3">
                    <div class="flex-1 min-w-40">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Option name</label>
                        <input type="text" :name="field(option, 'name')" x-model="option.name" required maxlength="40" placeholder="e.g. Distance" class="{{ $field }} border-gray-200">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Show as</label>
                        <select :name="field(option, 'display')" x-model="option.display" class="{{ $field }} border-gray-200">
                            @foreach(\App\Models\ProductOption::DISPLAYS as $value => $text)
                            <option value="{{ $value }}">{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="move(options, o, -1)" :disabled="o === 0" class="px-2 py-2 text-xs text-gray-500 hover:bg-gray-100 rounded-lg disabled:opacity-30" aria-label="Move option up">&uarr;</button>
                        <button type="button" @click="move(options, o, 1)" :disabled="o === options.length - 1" class="px-2 py-2 text-xs text-gray-500 hover:bg-gray-100 rounded-lg disabled:opacity-30" aria-label="Move option down">&darr;</button>
                        <button type="button" @click="removeFrom(options, o, option.name || 'this option', 'All stock for this product will be reset when you save.')"
                            class="px-3 py-2 text-xs font-medium text-red-600 hover:bg-red-50 rounded-lg">Remove</button>
                    </div>
                </div>

                <div class="flex items-center justify-between mt-4 mb-2">
                    <p class="text-xs font-medium text-gray-500">Values</p>
                    <label class="flex items-center gap-1.5 text-xs text-gray-500">
                        <input type="checkbox" x-model="option.photos" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Each value has its own photo
                    </label>
                </div>

                <div class="space-y-2">
                    <template x-for="(value, v) in option.values" :key="value.key">
                        <div class="bg-gray-50 rounded-lg p-3">
                            <input type="hidden" :name="field(option, 'id', value)" :value="value.id" :disabled="!value.id">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="text" :name="field(option, 'label', value)" x-model="value.label" required maxlength="60"
                                    :placeholder="option.display === 'swatches' ? 'e.g. Army Green' : 'e.g. 60K'" class="flex-1 min-w-32 {{ $field }} border-gray-200 bg-white">
                                <template x-if="option.display === 'swatches'">
                                    <div class="flex items-center gap-2">
                                        <input type="color" x-model="value.hex" class="w-10 h-10 rounded border border-gray-200 p-0.5 bg-white" aria-label="Swatch color">
                                        <input type="text" :name="field(option, 'hex', value)" x-model="value.hex" class="w-24 {{ $field }} border-gray-200 bg-white font-mono text-xs" aria-label="Swatch hex">
                                    </div>
                                </template>
                                <div class="flex items-center gap-1">
                                    <button type="button" @click="move(option.values, v, -1)" :disabled="v === 0" class="px-2 py-2 text-xs text-gray-500 hover:bg-gray-200 rounded-lg disabled:opacity-30" aria-label="Move value up">&uarr;</button>
                                    <button type="button" @click="move(option.values, v, 1)" :disabled="v === option.values.length - 1" class="px-2 py-2 text-xs text-gray-500 hover:bg-gray-200 rounded-lg disabled:opacity-30" aria-label="Move value down">&darr;</button>
                                    <button type="button" @click="removeFrom(option.values, v, value.label || 'this value', 'Its stock will be deleted when you save.')"
                                        x-show="option.values.length > 1" class="px-2 py-2 text-xs font-medium text-red-600 hover:bg-red-50 rounded-lg">Remove</button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3" x-show="option.photos">
                                <template x-for="side in ['front', 'back']" :key="side">
                                    <div class="flex items-center gap-3">
                                        <img :src="value[side]" x-show="value[side]" class="w-14 h-14 rounded bg-gray-100 object-contain border border-gray-200">
                                        <div class="flex-1">
                                            <label class="block text-xs font-medium text-gray-500 mb-1">
                                                <span x-text="side === 'front' ? 'Photo' : 'Back photo (optional)'"></span>
                                                <span x-show="value[side]" class="text-gray-400">(upload to replace)</span>
                                            </label>
                                            <input type="file" :name="field(option, side + '_image', value)" accept="image/png,image/jpeg,image/webp" class="text-xs text-gray-600">
                                            <label x-show="value[side]" class="flex items-center gap-1.5 text-xs text-gray-500 mt-1">
                                                <input type="checkbox" :name="field(option, 'remove_' + side, value)" value="1" class="rounded border-gray-300"> Remove
                                            </label>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <button type="button" @click="addValue(option)" class="mt-2 px-3 py-1.5 text-xs font-medium text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors">+ Add Value</button>
            </div>
        </template>
    </div>

    <p class="text-xs text-gray-400 mt-3" x-show="options.length > 0">
        <span x-text="combinations()"></span> combination(s) to stock. The first option is picked for the buyer when the page opens.
        Adding a new option to a product that already has stock moves that stock to the new option's first value.
    </p>
</div>

@once
@push('scripts')
<script>
    function productOptions(rows) {
        return {
            options: rows,
            next: rows.length,

            // options[o0][name], or options[o0][values][v0][label] when a value is given
            field(option, name, value) {
                return 'options[' + option.key + ']' + (value ? '[values][' + value.key + ']' : '') + '[' + name + ']';
            },

            blankValue(option, label) {
                return { key: 'v' + option.next++, id: null, label: label || '', hex: '#888888', front: null, back: null };
            },

            add(preset) {
                const option = { key: 'o' + this.next++, id: null, name: preset, display: 'buttons', photos: false, next: 0, values: [] };
                if (preset === 'Color') {
                    option.display = 'swatches';
                    option.photos = true;
                }
                const labels = preset === 'Size' ? ['S', 'M', 'L', 'XL'] : [''];
                labels.forEach(label => option.values.push(this.blankValue(option, label)));
                this.options.push(option);
            },

            addValue(option) {
                option.values.push(this.blankValue(option));
            },

            move(list, index, by) {
                list.splice(index + by, 0, list.splice(index, 1)[0]);
            },

            // Anything already saved asks first, because its stock goes with it.
            removeFrom(list, index, name, message) {
                const remove = () => list.splice(index, 1);
                if (!list[index].id) return remove();
                askToConfirm({ title: 'Remove ' + name + '?', message, label: 'Remove', tone: 'red' }, remove);
            },

            combinations() {
                return this.options.reduce((total, option) => total * option.values.length, 1);
            },
        };
    }
</script>
@endpush
@endonce
