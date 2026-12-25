THANK YOU FOR APPLYING

Hi {!! $application->full_name !!}, thank you for applying to volunteer with RiCON. We can't add you to our volunteer crew this time.

@if($application->decision_note)
{!! $application->decision_note !!}

@endif
You're welcome to apply again later, especially if your experience or training has changed.

See volunteer roles:
{!! route('volunteer.index') !!}

Questions? Email us at partnership@ricon.ph
