Hi {!! $volunteer->application->full_name !!},

{!! $changed ? 'We corrected your hours for ' . $volunteer->race->name . '. These are the right ones.' : 'Thank you for volunteering at ' . $volunteer->race->name . '.' !!}

Hours worked: {!! $hours !!}
@if($reward)
You earned: {!! $reward !!}
Use it by: {!! $useBy->format('F j, Y') !!}

{!! $volunteer->reward === 'kit' ? 'A free race kit pays the full entry fee in selected categories.' : 'Your credit comes off the fee when you enter a RiCON race. Anything left stays for next time.' !!} Volunteer again before that date and you get another year to use it.

{!! $account ? 'Go to your dashboard:' : 'To use it, create an account with this email address:' !!}
{!! $account ? route('dashboard') : route('register') !!}
@endif

Thank you for being part of the village.
Questions? Email us at partnership@ricon.ph
