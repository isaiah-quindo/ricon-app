{{-- One race entry with its bib. $entry. Never show admin_notes: they can hold private remarks. --}}
@php
$race = $entry->raceCategory->race;
$name = "{$entry->first_name} {$entry->last_name}";
$fee = $entry->group?->isGroup() ? 'paid with your group' : ($entry->price_paid !== null ? '₱' . number_format((float) $entry->price_paid, 2) : null);
$covered = false;
if ($entry->credit_amount) {
    $covered = (float) $entry->price_paid === 0.0;
    $fee = match (true) {
        $covered && $entry->usedFreeKit() => 'free with your race kit',
        default => ($covered ? 'paid with ' : "{$fee} plus ") . ($entry->usedFreeKit() ? 'your free race kit' : \App\Services\VolunteerCredits::peso((float) $entry->credit_amount) . ' volunteer credit'),
    };
}
@endphp
<article class="bg-white border border-gray-200 rounded-2xl overflow-hidden sm:flex">
    <div class="flex-1 min-w-0 p-6 md:p-7 flex flex-col">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 mb-3">
            @include('runner.partials.status', ['status' => $entry->status, 'noPayment' => $covered])
            <p class="text-orange-700 font-semibold">{{ $race->countdownLabel() }}</p>
        </div>
        <h3 class="text-gray-900 font-bold text-2xl leading-tight break-words">{{ $race->name }}</h3>
        <p class="text-gray-600 mt-1.5">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
        <p class="text-gray-900 mt-4 break-words"><strong class="font-semibold">{{ $name }}</strong> is entered in {{ $entry->raceCategory->name }}{{ $fee ? ", {$fee}" : '' }}.</p>

        @if($entry->status === 'rejected')
        @if($entry->credit_amount)<p class="text-gray-900 mt-3">You got your {{ $entry->usedFreeKit() ? 'free race kit' : 'volunteer credit' }} back.</p>@endif
        <p class="text-gray-600 mt-3">We emailed you the reason. Questions? Write to <a href="mailto:{{ $race->contact_email }}" class="text-orange-700 font-semibold hover:underline [overflow-wrap:anywhere]">{{ $race->contact_email }}</a>.</p>
        @elseif($entry->isEditableByRunner())
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-auto pt-5">
            <a href="{{ route('runner.races.edit', $entry) }}" aria-label="Edit details for {{ $name }}" class="text-orange-700 font-semibold hover:underline">Edit Details</a>
            <span class="text-gray-600">until {{ $race->runnerEditsUntil()->format('M j, Y') }}</span>
        </p>
        @endif
    </div>
    @if($entry->status !== 'rejected')
    @include('runner.partials.bib', ['top' => $entry->raceCategory->name, 'main' => $entry->status === 'approved' ? $entry->formatted_bib : null, 'empty' => 'Bib after approval'])
    @endif
</article>
