WE NEED VOLUNTEERS FOR {!! Str::upper($race->name) !!}

Hi {!! $application->full_name !!}, we're looking for people to help at {!! $race->name !!}.

Race dates: {!! $race->dateLabel() !!}{!! $race->location ? ', ' . $race->location : '' !!}

Tell us the roles you'd like and when you're free. We'll email you once we've planned the roles.

Offer to help:
{!! route('volunteer.offer.edit', $race) !!}

Can't make it this time? You don't need to do anything.
Questions? Email us at partnership@ricon.ph
