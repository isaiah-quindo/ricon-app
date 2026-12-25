@extends('emails.volunteer._layout')
@section('title', $waitlisted ? "You're on the waitlist" : 'Your role: ' . $volunteer->role->name)
@section('preview', $volunteer->race->name . ', ' . $volunteer->race->dateLabel())

@section('content')
@if($waitlisted)
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $volunteer->application->full_name }}, thank you for volunteering for {{ $volunteer->race->name }}. {{ $changed ? 'We changed our plan, and you' : 'All roles are filled for now, so you' }} are on the waitlist.</p>
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">We'll email you if a spot opens up.</p>
@else
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $volunteer->application->full_name }}, {{ $changed ? 'your assignment for ' . $volunteer->race->name . ' changed. This is the new one.' : 'thank you for volunteering for ' . $volunteer->race->name . '. Here is your role.' }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;">
    <tr>
        <td style="background-color:#f9fafb; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; font-size:17px; line-height:1.6; color:#4b5563;">
            <p style="margin:0 0 16px;"><strong style="color:#111827;">{{ $volunteer->role->name }}</strong><br>{{ $volunteer->role->description }}</p>
            @if($lines = $volunteer->scheduleLines(hours: true))
            <p style="margin:0 0 16px;"><strong style="color:#111827;">When you'll help:</strong>@foreach($lines as $line)<br>{{ $line }}@endforeach</p>
            @endif
            <p style="margin:0;"><strong style="color:#111827;">Race dates:</strong> {{ $volunteer->race->dateLabel() }}{{ $volunteer->race->location ? ', ' . $volunteer->race->location : '' }}</p>
        </td>
    </tr>
</table>
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">We'll send you the exact place {{ $volunteer->schedule ? '' : 'and times ' }}before the race. If you can't make it, {{ $volunteer->application->user_id ? 'tell us on your volunteer page' : 'email us' }} so we can find someone else.</p>
@endif

@if($volunteer->application->user_id)
@include('emails.volunteer._button', ['url' => route('volunteer.dashboard'), 'label' => 'Go to My Volunteer Page'])
@endif

<p style="margin:0; font-size:16px; line-height:1.6; color:#4b5563;">Thank you for being part of the village.</p>
@endsection
