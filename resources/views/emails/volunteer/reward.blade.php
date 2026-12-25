@extends('emails.volunteer._layout')
@section('title', $reward ? 'You earned: ' . $reward : 'Your volunteer hours')
@section('preview', $volunteer->race->name . ', ' . $hours)

@section('content')
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $volunteer->application->full_name }}, {{ $changed ? 'we corrected your hours for ' . $volunteer->race->name . '. These are the right ones.' : 'thank you for volunteering at ' . $volunteer->race->name . '.' }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;">
    <tr>
        <td style="background-color:#f9fafb; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; font-size:17px; line-height:1.6; color:#4b5563;">
            <p style="margin:0;"><strong style="color:#111827;">Hours worked:</strong> {{ $hours }}</p>
            @if($reward)
            <p style="margin:12px 0 0;"><strong style="color:#111827;">You earned:</strong> {{ $reward }}</p>
            <p style="margin:12px 0 0;"><strong style="color:#111827;">Use it by:</strong> {{ $useBy->format('F j, Y') }}</p>
            @endif
        </td>
    </tr>
</table>
@if($reward)
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">{{ $volunteer->reward === 'kit' ? 'A free race kit pays the full entry fee in selected categories.' : 'Your credit comes off the fee when you enter a RiCON race. Anything left stays for next time.' }} Volunteer again before that date and you get another year to use it.</p>
@if($account)
@include('emails.volunteer._button', ['url' => route('dashboard'), 'label' => 'Go to My Dashboard'])
@else
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">To use it, create an account with this email address.</p>
@include('emails.volunteer._button', ['url' => route('register'), 'label' => 'Create My Account'])
@endif
@endif
<p style="margin:0; font-size:16px; line-height:1.6; color:#4b5563;">Thank you for being part of the village.</p>
@endsection
