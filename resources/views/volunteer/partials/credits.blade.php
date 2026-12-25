{{-- What they earned by volunteering, and what's left. $credits (VolunteerCredits), $card --}}
@php
$balance = $credits->balance();
$kits = $credits->kits();
$peso = \App\Services\VolunteerCredits::peso(...);
@endphp
<section class="{{ $card }} p-6">
    <h2 class="text-gray-900 font-bold text-lg">My credits</h2>
    @if($credits->isEmpty())
    <p class="text-gray-600 mt-2">{{ $credits->earned()->isEmpty() ? 'Earn race credit or a free race kit when you volunteer. We add it here after the race.' : 'You have nothing left to use right now. Volunteer again to earn more.' }}</p>
    @else
    <p class="mt-3 text-gray-900 font-bold text-3xl leading-tight tabular-nums">{{ $balance > 0 ? $peso($balance) : $kits . ' free race ' . Str::plural('kit', $kits) }}</p>
    @if($balance > 0 && $kits)<p class="text-gray-900 font-semibold">and {{ $kits }} free race {{ Str::plural('kit', $kits) }}</p>@endif
    <p class="text-gray-600 mt-1">Expires {{ $credits->expiresOn()->format('F j, Y') }}</p>
    @endif

    @if($credits->earned()->isNotEmpty())
    <h3 class="mt-5 pt-5 border-t border-gray-200 text-gray-900 font-bold">History</h3>
    <table class="w-full mt-2 text-sm text-left">
        <thead>
            <tr class="text-gray-600">
                <th scope="col" class="py-2 pr-3 font-medium">Race</th>
                <th scope="col" class="py-2 pr-3 font-medium text-right">Hours</th>
                <th scope="col" class="py-2 font-medium text-right">Earned</th>
            </tr>
        </thead>
        @foreach($credits->earned()->reverse() as $row)
        @php
        $volunteer = $row['volunteer'];
        $notes = $volunteer->heldUses->map(fn ($use) => ($use->reward === 'kit' ? 'Used' : $peso($use->amount) . ' used') . " for {$use->registration->raceCategory->name}, {$use->registration->raceCategory->race->name}");
        if ($row['expired'] && $row['left'] > 0) $notes->push('Expired ' . $row['expires_on']->format('M j, Y'));
        @endphp
        <tbody class="border-t border-gray-200 align-top">
            <tr>
                <td class="py-3 pr-3">
                    <span class="block text-gray-900 font-semibold break-words">{{ $volunteer->race->name }}</span>
                    <span class="block text-gray-600">{{ $volunteer->race->dateLabel() }}</span>
                </td>
                <td class="py-3 pr-3 text-right text-gray-900 tabular-nums">{{ $volunteer->hours }}</td>
                <td class="py-3 text-right text-gray-900 font-semibold tabular-nums whitespace-nowrap">{{ $volunteer->reward === 'kit' ? 'Free kit' : $peso($volunteer->reward_amount) }}</td>
            </tr>
            @if($notes->isNotEmpty())
            <tr><td colspan="3" class="pb-3 text-gray-600 break-words">@foreach($notes as $note)<span class="block">{{ $note }}</span>@endforeach</td></tr>
            @endif
        </tbody>
        @endforeach
    </table>
    @endif
</section>
