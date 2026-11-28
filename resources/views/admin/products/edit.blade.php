@extends('layouts.admin')
@section('title', 'Edit ' . $product->name)

@section('content')

@php
$grid = $product->stockGrid();
// A switch per combination only makes sense when options combine
$canSwitchOff = $product->options->count() > 1;
$rowsTitle = $product->options->take(max(1, $product->options->count() - 1))->pluck('name')->implode(' / ') ?: 'Item';
@endphp

<div class="mb-6">
    <a href="{{ route('admin.products.index') }}" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        Back to Inventory
    </a>
</div>

<div class="max-w-3xl space-y-6">

    {{-- Stock --}}
    <div class="bg-white rounded-xl border border-gray-200 p-6" x-data>
        <h2 class="text-base font-semibold text-gray-800 mb-1">Stock: {{ $product->name }}</h2>
        <p class="text-sm text-gray-500 mb-5">
            Enter how many are on hand and available to sell. Orders take stock out automatically when placed and
            give it back when cancelled or rejected. Use <span class="font-semibold">+</span> and <span class="font-semibold">&minus;</span> to adjust by one, or type a number. Changes apply when you save.
            @if($canSwitchOff)
            Untick <span class="font-semibold">Available</span> for a combination you don't sell: it is hidden from the shop instead of showing as sold out.
            @endif
        </p>

        <form method="POST" action="{{ route('admin.products.updateStock', $product) }}">
            @csrf
            @method('PATCH')
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100">
                            <th class="pb-2 pr-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $rowsTitle }}</th>
                            @foreach($grid['columns'] as $column)
                            <th class="pb-2 px-2 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $column?->label ?? 'Stock' }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($grid['rows'] as $row)
                        <tr>
                            <td class="py-3 pr-4 whitespace-nowrap">
                                @include('admin.products._row_label', ['values' => $row['values']])
                            </td>
                            @foreach($row['cells'] as $v)
                            @php $name = ($v ? $product->labelFor($v) : '') ?: $product->name; @endphp
                            <td class="py-3 px-2 text-center">
                                @if($v)
                                <div x-data="{ n: {{ old("stock.{$v->id}", $v->stock) }}, on: @js((bool) old("available.{$v->id}", $v->is_available)) }" class="inline-flex flex-col items-center">
                                    <input type="hidden" name="original[{{ $v->id }}]" value="{{ old("original.{$v->id}", $v->stock) }}">
                                    {{-- Joined stepper: [ - | n | + ] --}}
                                    <div :class="on || 'opacity-40 pointer-events-none'" class="inline-flex items-stretch h-9 rounded-lg border border-gray-200 bg-white overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500 focus-within:border-transparent">
                                        <button type="button" @click="n = Math.max(0, (n || 0) - 1)" :disabled="(n || 0) <= 0"
                                            class="w-8 flex items-center justify-center text-gray-500 hover:text-indigo-600 hover:bg-gray-50 disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-gray-500 disabled:cursor-not-allowed"
                                            aria-label="Remove one {{ $name }}">&minus;</button>
                                        <input type="number" name="stock[{{ $v->id }}]" x-model.number="n" min="0"
                                            aria-label="{{ $name }} stock"
                                            class="w-12 border-0 border-x border-gray-200 p-0 text-sm text-center focus:outline-none focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                        <button type="button" @click="n = (n || 0) + 1"
                                            class="w-8 flex items-center justify-center text-gray-500 hover:text-indigo-600 hover:bg-gray-50"
                                            aria-label="Add one {{ $name }}">+</button>
                                    </div>
                                    {{-- Always reserve this line so every stepper in a row lines up --}}
                                    <span class="h-4 mt-1 text-[11px] leading-4 text-gray-400">{{ ($sold[$v->id] ?? 0) ? $sold[$v->id] . ' sold' : '' }}</span>
                                    @if($canSwitchOff)
                                    <label class="inline-flex items-center gap-1 text-[11px] leading-4" :class="on ? 'text-gray-500' : 'text-red-600 font-medium'">
                                        <input type="hidden" name="available[{{ $v->id }}]" value="0">
                                        <input type="checkbox" name="available[{{ $v->id }}]" value="1" x-model="on"
                                            class="w-3.5 h-3.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" aria-label="{{ $name }} is available">
                                        <span x-text="on ? 'Available' : 'Not sold'">Available</span>
                                    </label>
                                    @endif
                                </div>
                                @endif
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($errors->has('stock.*'))
            <p class="text-xs text-red-500 mt-2">Stock must be a whole number of 0 or more.</p>
            @endif
            <div class="flex justify-end mt-5">
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save Stock</button>
            </div>
        </form>
    </div>

    {{-- Photos per combination --}}
    @if($product->options->count() > 1)
    <details class="bg-white rounded-xl border border-gray-200 p-6" @if($product->variants->contains(fn($v) => $v->image) || $errors->has('photos.*')) open @endif>
        <summary class="cursor-pointer text-base font-semibold text-gray-800">Photos per combination <span class="text-sm font-normal text-gray-400">(optional)</span></summary>
        <p class="text-sm text-gray-500 mt-2 mb-5">
            Use this when the product looks different for every combination, for example each {{ $product->options->pluck('name')->implode(' and ') }}.
            A photo here is shown instead of the option photos once the buyer has picked that combination.
        </p>

        <form method="POST" action="{{ route('admin.products.updateVariantPhotos', $product) }}" enctype="multipart/form-data">
            @csrf
            @method('PATCH')
            <div class="divide-y divide-gray-100">
                @foreach($grid['rows'] as $row)
                @foreach($row['cells'] as $v)
                @continue(! $v)
                <div class="flex flex-wrap items-center gap-3 py-3">
                    @if($v->image_url)
                    <img src="{{ $v->image_url }}" alt="" class="w-12 h-12 rounded bg-gray-100 object-contain border border-gray-200">
                    @else
                    <span class="w-12 h-12 rounded bg-gray-50 border border-dashed border-gray-200"></span>
                    @endif
                    <p class="flex-1 min-w-40 text-sm text-gray-800">{{ $product->labelFor($v) }}</p>
                    <input type="file" name="photos[{{ $v->id }}]" accept="image/png,image/jpeg,image/webp" class="text-xs text-gray-600" aria-label="Photo for {{ $product->labelFor($v) }}">
                    @if($v->image_url)
                    <label class="flex items-center gap-1.5 text-xs text-gray-500">
                        <input type="checkbox" name="remove[{{ $v->id }}]" value="1" class="rounded border-gray-300"> Remove
                    </label>
                    @endif
                </div>
                @endforeach
                @endforeach
            </div>
            @if($errors->has('photos.*'))
            <p class="text-xs text-red-500 mt-2">Photos must be JPG, PNG or WebP images up to 5MB.</p>
            @endif
            <div class="flex justify-end mt-5">
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save Photos</button>
            </div>
        </form>
    </details>
    @endif

    {{-- Details --}}
    <div class="bg-white rounded-xl border border-gray-200 p-6">
        <div class="flex items-center justify-between mb-6">
            <h2 class="text-base font-semibold text-gray-800">Product Details</h2>
            <a href="{{ route('shop.index') }}#{{ $product->slug }}" target="_blank" class="text-xs text-indigo-600 hover:underline">View on shop &nearr;</a>
        </div>

        <form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('admin.products._form')
            <div class="flex justify-end mt-8 pt-5 border-t border-gray-100">
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save Details</button>
            </div>
        </form>
    </div>
</div>

@endsection
