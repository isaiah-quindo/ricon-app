{{-- A volunteer's membership card, in the proportions of a plastic card. $user, $application (approved or under review).
     Under review it's a pale outline with no ID, so nobody can mistake it for the real one. --}}
@php
$isMember = ! $application->isOpen();
$small = $isMember ? 'text-gray-300' : 'text-gray-600';
$since = $isMember ? ($application->reviewed_at ?? $application->created_at) : $application->created_at;
@endphp
<div data-membership-card="{{ $isMember ? 'member' : 'pending' }}" role="group" aria-label="{{ $isMember ? 'Your volunteer membership card' : 'Your membership card, waiting for approval' }}"
    class="[container-type:inline-size] relative w-full aspect-[1.586] max-w-96 rounded-2xl overflow-hidden {{ $isMember ? 'text-white shadow-xl ring-1 ring-black/10 bg-gradient-to-br from-gray-800 via-gray-900 to-black' : 'text-gray-900 bg-gray-100 border-2 border-dashed border-gray-400' }}">
    @if($isMember)
    <div class="absolute inset-0 bg-cover bg-center opacity-[0.06]" style="background-image: url('/images/pattern-2.svg')"></div>
    <div class="absolute inset-x-0 bottom-0 h-1.5 bg-orange-600"></div>
    @endif

    <div class="relative h-full flex flex-col justify-between p-5 pb-6">
        <div class="flex items-center justify-between gap-3">
            <img src="{{ $isMember ? '/ricon-logo.svg' : '/ricon-logo-dark.svg' }}" alt="RiCON" class="h-6 w-auto {{ $isMember ? '' : 'grayscale opacity-60' }}">
            <p class="text-xs font-bold uppercase {{ $isMember ? 'tracking-[0.2em] text-orange-300' : 'tracking-wider text-orange-800' }}">{{ $isMember ? 'Volunteer' : $application->status->label() }}</p>
        </div>

        <div class="flex items-center gap-4">
            <x-avatar :user="$user" class="!rounded-xl w-[21cqw] h-[21cqw] text-2xl ring-2 ring-white/80" />
            <p class="min-w-0 {{ mb_strlen($user->name) > 24 ? 'text-base' : 'text-xl' }} leading-tight font-bold line-clamp-3 [overflow-wrap:anywhere]">{{ $user->name }}</p>
        </div>

        <dl class="flex items-end justify-between gap-3">
            @if($application->volunteer_code || ! $isMember)
            <div>
                <dt class="text-xs {{ $small }}">Volunteer ID</dt>
                @if($isMember)
                <dd class="text-lg leading-6 font-bold tracking-wider tabular-nums">{{ $application->volunteer_code }}</dd>
                @else
                <dd class="leading-6 font-semibold">After approval</dd>
                @endif
            </div>
            @endif
            <div class="{{ $application->volunteer_code || ! $isMember ? 'text-right' : '' }}">
                <dt class="text-xs {{ $small }}">{{ $isMember ? 'Volunteer since' : 'Applied' }}</dt>
                <dd class="leading-6 font-semibold">{{ $since->timezone(\App\Models\Race::TIMEZONE)->format('M j, Y') }}</dd>
            </div>
        </dl>
    </div>
</div>
