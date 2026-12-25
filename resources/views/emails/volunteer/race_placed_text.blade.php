Hi {!! $volunteer->application->full_name !!},

@if($waitlisted)
Thank you for volunteering for {!! $volunteer->race->name !!}. {!! $changed ? 'We changed our plan, and you' : 'All roles are filled for now, so you' !!} are on the waitlist.

We'll email you if a spot opens up.
@else
{!! $changed ? 'Your assignment for ' . $volunteer->race->name . ' changed. This is the new one.' : 'Thank you for volunteering for ' . $volunteer->race->name . '. Here is your role.' !!}

YOUR ROLE: {!! $volunteer->role->name !!}
{!! $volunteer->role->description !!}

@if($lines = $volunteer->scheduleLines(hours: true))
WHEN YOU'LL HELP
@foreach($lines as $line)
{!! $line !!}
@endforeach

@endif
Race dates: {!! $volunteer->race->dateLabel() !!}{!! $volunteer->race->location ? ', ' . $volunteer->race->location : '' !!}

We'll send you the exact place {!! $volunteer->schedule ? '' : 'and times ' !!}before the race. If you can't make it, {!! $volunteer->application->user_id ? 'tell us on your volunteer page' : 'email us' !!} so we can find someone else.
@endif

@if($volunteer->application->user_id)
Go to your volunteer page:
{!! route('volunteer.dashboard') !!}

@endif
Thank you for being part of the village.
Questions? Email us at partnership@ricon.ph
