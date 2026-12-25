{{-- Entries and revenue per category. $categories need taken_slots, approved_count and approved_revenue. --}}
<h2 class="text-base font-semibold text-gray-800 mt-8 mb-3">By category</h2>
<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-100">
        <thead class="bg-gray-50">
            <tr>
                @foreach(['Category', 'Pending', 'Approved', 'Revenue', 'Slots taken'] as $column)
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
            @foreach($categories as $category)
            @php
            $filled = $category->max_slots > 0 ? round($category->taken_slots / $category->max_slots * 100) : 0;
            @endphp
            <tr>
                <td class="px-6 py-4 font-semibold text-gray-900">
                    {{ $category->name }}
                    @unless($category->is_active)<span class="text-xs font-normal text-gray-500">(inactive)</span>@endunless
                </td>
                <td class="px-6 py-4">{{ number_format($category->taken_slots - $category->approved_count) }}</td>
                <td class="px-6 py-4">{{ number_format($category->approved_count) }}</td>
                <td class="px-6 py-4">₱{{ number_format($category->approved_revenue ?? 0, 2) }}</td>
                <td class="px-6 py-4">
                    <span class="whitespace-nowrap">{{ number_format($category->taken_slots) }} of {{ number_format($category->max_slots) }}</span>
                    <span class="text-gray-500">({{ $filled }}%)</span>
                    <div class="mt-1.5 h-1.5 min-w-24 max-w-48 bg-gray-100 rounded-full">
                        <div class="h-1.5 rounded-full {{ $filled >= 90 ? 'bg-red-500' : ($filled >= 70 ? 'bg-amber-500' : 'bg-green-500') }}" @style('width: ' . min($filled, 100) . '%')></div>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
