YOU'RE NOW A RICON VOLUNTEER

Hi {!! $application->full_name !!}, good news. We approved your application. Welcome to the crew.

WHAT HAPPENS NEXT
We'll email you when we need volunteers for a race. You can then choose the roles and hours that suit you.

@if($application->user_id)
Go to your volunteer page:
{!! route('volunteer.dashboard') !!}

@endif
Thank you for being part of the village.
Questions? Email us at partnership@ricon.ph
