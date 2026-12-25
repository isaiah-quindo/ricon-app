{{-- One race on the volunteer's page. $race, $offer (their application, null if they haven't applied). Shows their role as soon as an admin saves it, emailed or not. --}}
@php
use App\Enums\RaceVolunteerStatus as Status;

$isActive = $offer && $offer->status !== Status::Withdrawn;
$status = $isActive ? $offer->status : null;
$canEdit = $offer ? $offer->canEdit() : $race->isVolunteeringOpen();
$badge = match (true) {
    ! $isActive => null,
    $status === Status::Assigned => ['Assigned', 'bg-green-50 text-green-800'],
    $status === Status::Waitlisted => ['On the waitlist', 'bg-orange-50 text-orange-700'],
    default => ['Applied', 'bg-orange-50 text-orange-700'],
};
@endphp
<article class="bg-white border border-gray-200 rounded-2xl mb-6 overflow-hidden {{ $isActive ? '' : 'sm:flex' }}">
    @if(! $isActive)
    {{-- The race's logo on the same background for every race. Race logos are made for dark backgrounds. --}}
    <div data-photo class="relative w-full aspect-[2/1] sm:aspect-auto sm:w-2/5 sm:flex-none flex items-center justify-center p-6 bg-gray-900">
        <div class="absolute inset-0 bg-cover bg-center opacity-[0.07]" style="background-image: url('/images/pattern-2.svg')"></div>
        <img src="{{ $race->logo_url ?? '/ricon-logo.svg' }}" alt="" loading="lazy" class="relative w-full max-w-52 max-h-32 object-contain">
    </div>
    @endif
    <div class="flex-1 min-w-0 p-6 md:p-8">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-gray-900 font-bold text-xl">{{ $race->name }}</h3>
            <p class="text-gray-600 text-lg mt-1">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
            @if($isActive && $race->countdownLabel())<p class="text-orange-700 font-semibold mt-1">{{ $race->countdownLabel() }}</p>@endif
        </div>
        @if($badge)<span class="text-sm font-bold px-3 py-1.5 rounded-full {{ $badge[1] }}">{{ $badge[0] }}</span>@endif
    </div>

    @if(! $isActive)
    <p class="text-gray-600 text-lg mt-4">We need volunteers. Tell us the roles you'd like and when you're free.</p>
    @else
    <dl class="space-y-4 text-lg mt-5">
        @if($status === Status::Assigned)
        <div>
            <dt class="text-gray-500 text-sm">Your role</dt>
            <dd class="text-gray-900 font-semibold">{{ $offer->role?->name }}</dd>
            <dd class="text-gray-600 text-base mt-0.5">{{ $offer->role?->description }}</dd>
        </div>
        @elseif($offer->preferredRoles->isNotEmpty())
        <div><dt class="text-gray-500 text-sm">Roles you'd like</dt><dd class="text-gray-900">{{ $offer->preferredRoles->pluck('name')->implode(', ') }}</dd></div>
        @endif
        @if($status === Status::Assigned && $offer->schedule)
        <div><dt class="text-gray-500 text-sm">When you'll help</dt>@foreach($offer->scheduleLines(hours: true) as $line)<dd class="text-gray-900">{{ $line }}</dd>@endforeach</div>
        @elseif($lines = $offer->availabilityLines())
        <div><dt class="text-gray-500 text-sm">When you can help</dt>@foreach($lines as $line)<dd class="text-gray-900">{{ $line }}</dd>@endforeach</div>
        @endif
    </dl>
    <p class="text-gray-600 mt-5">{{ match ($status) {
        Status::Assigned => "We'll send you the exact place " . ($offer->schedule ? '' : 'and times ') . 'before the race.',
        Status::Waitlisted => "All roles are filled for now. We'll email you if a spot opens up.",
        default => "We'll email you once we've planned the roles.",
    } }}</p>
    @endif

    <div class="flex flex-wrap items-center gap-x-6 gap-y-3 mt-5">
        @if($canEdit && ! $isActive)
        <a href="{{ route('volunteer.offer.edit', $race) }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">Apply</a>
        @elseif($canEdit)
        <a href="{{ route('volunteer.offer.edit', $race) }}" class="text-orange-700 font-semibold hover:underline">Change my application</a>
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
    </div>
</article>
