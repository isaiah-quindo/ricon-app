WE GOT YOUR APPLICATION

Hi {!! $application->full_name !!}, thanks for stepping up to volunteer with RiCON. Our volunteer team reads every application, and yours is now with them.

@foreach($details as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

WHAT HAPPENS NEXT
@foreach($steps as $title => $text)
{{ $loop->iteration }}. {!! $title !!}: {!! $text !!}
@endforeach

View your application:
{!! route('volunteer.dashboard') !!}

Thanks for being part of the village.
Questions? Email us at partnership@ricon.ph
