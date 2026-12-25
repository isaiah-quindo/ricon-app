@extends('emails.volunteer._layout')
@section('title', 'We got your application')
@section('preview', 'Thanks for stepping up. Here is what happens next.')

@section('content')
<p style="margin:0 0 28px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $application->full_name }}, thanks for stepping up to volunteer with RiCON. Our volunteer team reads every application, and yours is now with them.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f9fafb; border-radius:12px; margin:0 0 32px;">
    <tr>
        <td style="padding:8px 20px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:16px; line-height:1.5;">
                @foreach($details as $label => $value)
                <tr>
                    <td valign="top" width="38%" style="padding:12px 12px 12px 0; color:#6b7280; {{ $loop->last ? '' : 'border-bottom:1px solid #eef0f3;' }}">{{ $label }}</td>
                    <td valign="top" style="padding:12px 0; color:#111827; font-weight:bold; {{ $loop->last ? '' : 'border-bottom:1px solid #eef0f3;' }}">{{ $value }}</td>
                </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>

<h2 style="margin:0 0 16px; font-size:20px; line-height:1.3; color:#111827;">What happens next</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;">
    @foreach($steps as $title => $text)
    <tr>
        <td valign="top" width="28" style="padding:0 0 16px; font-size:17px; line-height:1.5; font-weight:bold; color:#c2410c;">{{ $loop->iteration }}</td>
        <td valign="top" style="padding:0 0 16px; font-size:16px; line-height:1.6; color:#4b5563;"><strong style="color:#111827;">{{ $title }}</strong><br>{{ $text }}</td>
    </tr>
    @endforeach
</table>

@include('emails.volunteer._button', ['url' => route('volunteer.dashboard'), 'label' => 'View My Application'])

<p style="margin:0; font-size:16px; line-height:1.6; color:#4b5563;">Thanks for being part of the village.</p>
@endsection
