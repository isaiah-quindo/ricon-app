{{-- A race someone is volunteering for, with their role. $race, $offer. Shows their role as soon as an admin saves it, emailed or not. --}}
@php
use App\Enums\RaceVolunteerStatus as Status;

$isAssigned = $offer->status === Status::Assigned;
[$label, $colors] = match ($offer->status) {
    Status::Assigned   => ['Assigned', 'bg-green-50 text-green-800'],
    Status::Waitlisted => ['On the waitlist', 'bg-orange-50 text-orange-700'],
    default            => ['Applied', 'bg-orange-50 text-orange-700'],
};
$hasSchedule = $isAssigned && $offer->schedule;
$lines = $hasSchedule ? $offer->scheduleLines(hours: true) : $offer->availabilityLines();
@endphp
<article class="bg-white border border-gray-200 rounded-2xl overflow-hidden sm:flex">
    <div class="flex-1 min-w-0 p-6 md:p-7">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 mb-3">
            <span class="text-sm font-bold px-3 py-1.5 rounded-full {{ $colors }}">{{ $label }}</span>
            <p class="text-orange-700 font-semibold">{{ $race->countdownLabel() }}</p>
        </div>
        <h3 class="text-gray-900 font-bold text-2xl leading-tight break-words">{{ $race->name }}</h3>
        <p class="text-gray-600 mt-1.5">{{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>

        @if($isAssigned && $offer->role?->description)<p class="text-gray-900 mt-4">{{ $offer->role->description }}</p>@endif
        <dl class="space-y-3 mt-4">
            @if(! $isAssigned && $offer->preferredRoles->isNotEmpty())
            <div><dt class="text-gray-600 text-sm">Roles you'd like</dt><dd class="text-gray-900">{{ $offer->preferredRoles->pluck('name')->implode(', ') }}</dd></div>
            @endif
            @if($lines)
            <div><dt class="text-gray-600 text-sm">{{ $hasSchedule ? "When you'll help" : 'When you can help' }}</dt>@foreach($lines as $line)<dd class="text-gray-900 font-semibold">{{ $line }}</dd>@endforeach</div>
            @endif
        </dl>
        <p class="text-gray-600 mt-4">{{ match ($offer->status) {
            Status::Assigned => "We'll send you the exact place " . ($hasSchedule ? '' : 'and times ') . 'before the race.',
            Status::Waitlisted => "All roles are filled for now. We'll email you if a spot opens up.",
            default => "We'll email you once we've planned the roles.",
        } }}</p>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-3 mt-5">
            @if($offer->canEdit())
            <a href="{{ route('volunteer.offer.edit', $race) }}" class="text-orange-700 font-semibold hover:underline">Change my application</a>
            @endif
            <form method="POST" action="{{ route('volunteer.offer.withdraw', $race) }}" data-confirm="Stop volunteering for {{ $race->name }}?"
                data-confirm-message="We'll give your spot to someone else."
                data-confirm-label="I Can't Make It"
                data-confirm-tone="red">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-gray-600 font-semibold hover:text-gray-900 hover:underline">I can't make it</button>
            </form>
        </div>
    </div>
    @include('runner.partials.bib', ['top' => $isAssigned ? 'Your role' : 'Volunteer', 'main' => $isAssigned ? $offer->role?->name : null, 'empty' => $offer->status === Status::Waitlisted ? 'No role yet' : 'Role after planning'])
</article>
