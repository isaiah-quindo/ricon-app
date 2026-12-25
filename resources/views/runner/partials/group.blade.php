{{-- A group this person booked. $group. Only names, categories, status and bibs: the rest is private to each runner. --}}
@php
$race = $group->registrations->first()->raceCategory->race;
$payment = ['verified' => 'Payment received', 'rejected' => 'Payment not accepted'][$group->payment_status] ?? 'Payment being checked';
$confirmed = $group->registrations->where('status', 'approved')->count();
@endphp
<article class="bg-white border border-gray-200 rounded-2xl overflow-hidden">
    <div class="p-6 md:p-7">
        <h3 class="text-gray-900 font-bold text-2xl leading-tight break-words">{{ $race->name }}</h3>
        <p class="text-gray-600 mt-1.5">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
        <p class="text-gray-900 mt-4">{{ $payment }}: <strong class="font-semibold tabular-nums">₱{{ number_format((float) $group->total_due, 2) }}</strong></p>
        <p class="text-gray-600">Reference {{ $group->reference_code }}</p>
        @if($group->payment_status === 'rejected')
        <p class="text-gray-600 mt-3">Write to <a href="mailto:{{ $race->contact_email }}" class="text-orange-700 font-semibold hover:underline [overflow-wrap:anywhere]">{{ $race->contact_email }}</a> about this payment.</p>
        @endif
    </div>
    <details class="group border-t border-gray-200">
        <summary class="flex items-center justify-between gap-4 px-6 md:px-7 py-4 cursor-pointer list-none [&::-webkit-details-marker]:hidden hover:bg-gray-50 transition-colors">
            <span class="text-gray-900 font-semibold">{{ $group->registrations->count() }} {{ Str::plural('runner', $group->registrations->count()) }}, {{ $confirmed }} confirmed</span>
            <x-heroicon-o-chevron-down class="stroke-2 w-5 h-5 text-gray-500 transition-transform group-open:rotate-180" />
        </summary>
        <ul class="px-6 md:px-7 border-t border-gray-200 divide-y divide-gray-200/60">
            @foreach($group->registrations->sortBy(fn ($r) => mb_strtolower("{$r->first_name} {$r->last_name}")) as $member)
            <li class="py-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div class="min-w-0">
                    <p class="text-gray-900 font-semibold break-words">{{ $member->first_name }} {{ $member->last_name }}</p>
                    <p class="text-gray-600">{{ $member->raceCategory->name }}{{ $member->status === 'approved' && $member->formatted_bib ? ', bib ' . $member->formatted_bib : '' }}</p>
                </div>
                @include('runner.partials.status', ['status' => $member->status])
            </li>
            @endforeach
        </ul>
    </details>
</article>
