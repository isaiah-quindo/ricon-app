@extends('layouts.admin')
@section('title', 'Inventory')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <div>
        <h2 class="text-base font-semibold text-gray-800">Merch Inventory</h2>
        <p class="text-sm text-gray-500">In stock is what can still be bought. Sold counts items on orders that haven't been cancelled or rejected.</p>
    </div>
    <a href="{{ route('admin.products.create') }}"
        class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">
        + New Product
    </a>
</div>

<div class="space-y-4">
    @forelse($products as $product)
    @php
    $grid = $product->stockGrid();
    $rowsTitle = $product->options->take(max(1, $product->options->count() - 1))->pluck('name')->implode(' / ') ?: 'Item';
    $thumb = $product->variants->map(fn($v) => $product->imageFor($v))->filter()->first();
    $inStock = $product->variants->where('is_available', true)->sum('stock');
    $committed = $product->variants->sum(fn($v) => $sold[$v->id] ?? 0);
    @endphp
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-4 px-5 py-4 border-b border-gray-100">
            <div class="flex items-center gap-4">
                @if($thumb)
                <img src="{{ $thumb }}" alt="" class="w-12 h-12 rounded-lg bg-gray-100 object-contain border border-gray-200">
                @endif
                <div>
                    <div class="flex items-center gap-2">
                        <p class="text-sm font-semibold text-gray-900">{{ $product->name }}</p>
                        @unless($product->is_active)
                        <span class="px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500 border border-gray-200">Hidden</span>
                        @endunless
                    </div>
                    <p class="text-xs text-gray-500">&#8369;{{ number_format($product->price, 2) }} &middot; /shop#{{ $product->slug }}</p>
                </div>
            </div>
            <div class="flex items-center gap-6">
                <div class="text-right">
                    <p class="text-xs text-gray-400">In stock</p>
                    <p class="text-lg font-bold {{ $inStock === 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $inStock }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs text-gray-400">Sold</p>
                    <p class="text-lg font-bold text-gray-900">{{ $committed }}</p>
                </div>
                <a href="{{ route('admin.products.edit', $product) }}"
                    class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors">
                    Edit &amp; Restock
                </a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $rowsTitle }}</th>
                        @foreach($grid['columns'] as $column)
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $column?->label ?? 'Stock' }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($grid['rows'] as $row)
                    <tr>
                        <td class="px-5 py-2.5 whitespace-nowrap">
                            @include('admin.products._row_label', ['values' => $row['values']])
                        </td>
                        @foreach($row['cells'] as $v)
                        <td class="px-4 py-2.5 text-center tabular-nums">
                            @if($v && ! $v->is_available)
                            <span class="text-xs text-gray-400">Not sold</span>
                            @elseif($v)
                            <span class="font-semibold {{ $v->stock === 0 ? 'text-red-600' : ($v->stock <= 5 ? 'text-amber-600' : 'text-gray-900') }}">{{ $v->stock }}</span>
                            @if($sold[$v->id] ?? 0)
                            <span class="text-xs text-gray-400">/ {{ $sold[$v->id] }} sold</span>
                            @endif
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @empty
    <div class="bg-white rounded-xl border border-gray-200 px-5 py-12 text-center text-sm text-gray-400">
        No products yet.
    </div>
    @endforelse
</div>

@endsection
