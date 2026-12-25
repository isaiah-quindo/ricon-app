{{-- One race on the volunteer's page. $race, $offer (null if they haven't offered). Shows only what we've emailed them. --}}
@php
use App\Enums\RaceVolunteerStatus as Status;

$isActive = $offer && $offer->status !== Status::Withdrawn;
$told = $isActive ? $offer->emailed_status : null;
$canEdit = $offer ? $offer->canEdit() : $race->isVolunteeringOpen();
$badge = match (true) {
    ! $isActive => null,
    $told === Status::Assigned => ['Assigned', 'bg-green-50 text-green-800'],
    $told === Status::Waitlisted => ['On the waitlist', 'bg-orange-50 text-orange-700'],
    default => ['Offer sent', 'bg-orange-50 text-orange-700'],
};
@endphp
<article class="bg-white border border-gray-200 rounded-2xl p-6 md:p-8 mb-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-gray-900 font-bold text-xl">{{ $race->name }}</h3>
            <p class="text-gray-600 text-lg mt-1">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
        </div>
        @if($badge)<span class="text-sm font-bold px-3 py-1.5 rounded-full {{ $badge[1] }}">{{ $badge[0] }}</span>@endif
    </div>

    @if(! $isActive)
    <p class="text-gray-600 text-lg mt-4">We need volunteers. Tell us the roles you'd like and when you're free.</p>
    @else
    <dl class="space-y-4 text-lg mt-5">
        @if($told === Status::Assigned)
        <div>
            <dt class="text-gray-500 text-sm">Your role</dt>
            <dd class="text-gray-900 font-semibold">{{ $offer->emailedRole?->name }}</dd>
            <dd class="text-gray-600 text-base mt-0.5">{{ $offer->emailedRole?->description }}</dd>
        </div>
        @elseif($offer->preferredRoles->isNotEmpty())
        <div><dt class="text-gray-500 text-sm">Roles you'd like</dt><dd class="text-gray-900">{{ $offer->preferredRoles->pluck('name')->implode(', ') }}</dd></div>
        @endif
        @if($lines = $offer->availabilityLines())
        <div><dt class="text-gray-500 text-sm">When you can help</dt>@foreach($lines as $line)<dd class="text-gray-900">{{ $line }}</dd>@endforeach</div>
        @endif
    </dl>
    <p class="text-gray-600 mt-5">{{ match ($told) {
        Status::Assigned => "We'll send you the exact place and times before the race.",
        Status::Waitlisted => "All roles are filled for now. We'll email you if a spot opens up.",
        default => "We'll email you once we've planned the roles.",
    } }}</p>
    @endif

    <div class="flex flex-wrap items-center gap-x-6 gap-y-3 mt-5">
        @if($canEdit && ! $isActive)
        <a href="{{ route('volunteer.offer.edit', $race) }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Offer to Help</a>
        @elseif($canEdit)
        <a href="{{ route('volunteer.offer.edit', $race) }}" class="text-orange-700 font-semibold hover:underline">Change my offer</a>
        @endif
        @if($isActive)
        <form method="POST" action="{{ route('volunteer.offer.withdraw', $race) }}" data-confirm="Stop volunteering for {{ $race->name }}?"
            data-confirm-message="We'll give your spot to someone else."
            data-confirm-label="I Can't Make It"
            data-confirm-tone="red">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-gray-600 font-semibold hover:text-gray-900 hover:underline">I can't make it</button>
        </form>
        @endif
    </div>
</article>
