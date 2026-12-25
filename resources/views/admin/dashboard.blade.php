@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')
@php
$cards = array_filter([
    ['registrations', 'Registrations', 'To review', 'clipboard-document-list', route('admin.registrations.index', ['race' => 'all', 'status' => 'payment_submitted'])],
    ['groups', 'Group Payments', 'To verify', 'user-group', route('admin.registration-groups.index', ['race' => 'all', 'payment_status' => 'pending'])],
    ['orders', 'Shop Orders', 'To confirm', 'shopping-bag', route('admin.orders.index', ['status' => 'payment_submitted'])],
    ['volunteers', 'Volunteer Applications', 'To review', 'hand-raised', route('admin.volunteer-applications.index', ['status' => 'received'])],
], fn ($card) => $waiting[$card[0]] > 0);

foreach ($offers as $race) {
    $waiting["offers-{$race->id}"] = $race->offers_count;
    $cards[] = ["offers-{$race->id}", 'Volunteers to Assign', $race->name, 'hand-raised', route('admin.races.volunteers.index', [$race, 'status' => 'offered'])];
}

$heading = 'text-base font-semibold text-gray-800';
$cell = 'px-6 py-4 text-sm text-gray-700';
$series = [
    ['key' => 'entries', 'label' => 'Race entries', 'color' => '#4f46e5'],
    ['key' => 'shop', 'label' => 'Shop orders, with shipping', 'color' => '#ea580c'],
];
@endphp

<div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_17rem] items-start gap-6">

{{-- Needs attention: a right column on wide screens, on top below that --}}
<aside class="xl:order-last">
    <h2 class="{{ $heading }} mb-3">Needs attention</h2>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        @if($cards)
        <ul class="divide-y divide-gray-100">
            @foreach($cards as [$key, $label, $note, $icon, $url])
            <li>
                <a href="{{ $url }}" class="flex items-center gap-3 px-4 py-3.5 hover:bg-gray-50 transition-colors">
                    <span class="w-9 h-9 flex-shrink-0 rounded-lg flex items-center justify-center text-amber-600 bg-amber-50">
                        <x-dynamic-component :component="'heroicon-o-' . $icon" class="w-5 h-5" />
                    </span>
                    <span class="flex-1 min-w-0">
                        <span class="block text-sm font-medium text-gray-900">{{ $label }}</span>
                        <span class="block text-xs text-gray-500">{{ $note }}</span>
                    </span>
                    <span class="text-lg font-bold text-gray-900">{{ number_format($waiting[$key]) }}</span>
                </a>
            </li>
            @endforeach
        </ul>
        @else
        <p class="flex items-center gap-2 p-4 text-sm text-gray-700">
            <x-heroicon-o-check-circle class="w-5 h-5 text-green-600" /> You're all caught up.
        </p>
        @endif
    </div>
</aside>

<div class="min-w-0">
{{-- Races --}}
<section class="mb-8">
    <div class="flex items-center justify-between mb-3">
        <h2 class="{{ $heading }}">Open races</h2>
        <a href="{{ route('admin.races.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">All races</a>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-100">
            <thead class="bg-gray-50">
                <tr>
                    @foreach(['Race', 'Status', 'Slots taken', 'Pending', 'Revenue'] as $column)
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($races as $race)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-6 py-4 min-w-56">
                        <a href="{{ route('admin.races.show', $race) }}" class="text-sm font-semibold text-indigo-600 hover:underline">{{ $race->name }}</a>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $race->dateLabel() }}</p>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">@include('admin.races._status')</td>
                    <td class="{{ $cell }} whitespace-nowrap">{{ number_format($race->raceCategories->sum('taken_slots')) }} of {{ number_format($race->raceCategories->sum('max_slots')) }}</td>
                    <td class="{{ $cell }}">
                        @if($race->pending_count)
                        <a href="{{ route('admin.races.registrations', [$race, 'status' => 'payment_submitted']) }}" class="text-indigo-600 hover:underline">{{ number_format($race->pending_count) }}</a>
                        @else
                        0
                        @endif
                    </td>
                    <td class="{{ $cell }} whitespace-nowrap">₱{{ number_format($race->approved_revenue ?? 0) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">
                        No open races. <a href="{{ route('admin.races.index') }}" class="text-indigo-600 hover:underline">Go to Races</a>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

{{-- Revenue --}}
<section class="bg-white rounded-xl border border-gray-200 p-5">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <div>
            <h2 class="{{ $heading }}">Revenue, last {{ $days }} days</h2>
            <p class="text-xs text-gray-500 mt-0.5">By the day each payment was verified.</p>
        </div>
        <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50">
            @foreach([7, 30] as $option)
            <a href="{{ route('admin.dashboard', ['range' => $option]) }}" @if($days === $option) aria-current="true" @endif
                class="px-3 py-1 text-xs font-medium rounded-md transition-colors {{ $days === $option ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">{{ $option }} days</a>
            @endforeach
        </div>
    </div>

    {{-- The totals double as the chart's legend --}}
    <dl class="flex flex-wrap gap-x-10 gap-y-3 mb-5">
        @foreach($series as $line)
        <div>
            <dt class="flex items-center gap-2 text-sm text-gray-600">
                <span class="w-4 h-0.5 rounded-full" @style("background-color: {$line['color']}")></span> {{ $line['label'] }}
            </dt>
            <dd class="text-2xl font-bold text-gray-900 mt-0.5">₱{{ number_format($revenue->sum($line['key'])) }}</dd>
        </div>
        @endforeach
    </dl>

    <div class="relative h-64">
        <canvas id="revenueChart" role="img" aria-label="Revenue per day from race entries and shop orders."></canvas>
    </div>
</section>
</div>

</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const canvas = document.getElementById('revenueChart');
        if (!canvas || !window.Chart) return;
        const rows = @json($revenue);
        const peso = (n, digits = 0) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: digits, maximumFractionDigits: digits });

        new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: rows.map((row) => row.date),
                datasets: @json($series).map((line) => ({
                    label: line.label,
                    data: rows.map((row) => row[line.key]),
                    borderColor: line.color,
                    backgroundColor: line.color,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    pointHoverBorderColor: '#fff',
                    pointHoverBorderWidth: 2,
                })),
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (item) => ` ${item.dataset.label}: ${peso(item.parsed.y, 2)}` } },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: '#6b7280', maxRotation: 0, autoSkipPadding: 16 } },
                    y: {
                        beginAtZero: true,
                        suggestedMax: 1000,
                        border: { display: false },
                        grid: { color: '#f3f4f6' },
                        ticks: { color: '#6b7280', maxTicksLimit: 5, callback: (value) => peso(value) },
                    },
                },
            },
        });
    });
</script>
@endpush

@endsection
