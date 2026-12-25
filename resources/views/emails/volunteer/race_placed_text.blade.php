Hi {!! $volunteer->application->full_name !!},

@if($waitlisted)
Thank you for offering to help at {!! $volunteer->race->name !!}. {!! $changed ? 'We changed our plan, and you' : 'All roles are filled for now, so you' !!} are on the waitlist.

We'll email you if a spot opens up.
@else
{!! $changed ? 'Your role at ' . $volunteer->race->name . ' changed. This is your new one.' : 'Thank you for offering to help at ' . $volunteer->race->name . '. Here is your role.' !!}

YOUR ROLE: {!! $volunteer->role->name !!}
{!! $volunteer->role->description !!}

Race dates: {!! $volunteer->race->dateLabel() !!}{!! $volunteer->race->location ? ', ' . $volunteer->race->location : '' !!}

We'll send you the exact place and times before the race. If you can't make it, {!! $volunteer->application->user_id ? 'tell us on your volunteer page' : 'email us' !!} so we can find someone else.
@endif

@if($volunteer->application->user_id)
Go to your volunteer page:
{!! route('volunteer.dashboard') !!}

@endif
Thank you for being part of the village.
Questions? Email us at partnership@ricon.ph
