@extends('emails.volunteer._layout')
@section('title', 'We received your registration')
@section('preview', "We'll check your entry and email you once it's confirmed.")
@section('contact', $race->contact_email)

@section('content')
<p style="margin:0 0 28px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $name }}, thanks for registering. We'll check {{ $checks }}, which usually takes 2 to 3 days. {{ $organized ? 'Each runner gets an email with their bib number once they are confirmed.' : "We'll email your bib number once you're confirmed." }}</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f9fafb; border-radius:12px; margin:0 0 28px;">
    <tr>
        <td style="padding:8px 20px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:16px; line-height:1.5;">
                @foreach($details as $label => $value)
                <tr>
                    <td valign="top" width="42%" style="padding:12px 12px 12px 0; color:#6b7280; {{ $loop->last ? '' : 'border-bottom:1px solid #eef0f3;' }}">{{ $label }}</td>
                    <td valign="top" style="padding:12px 0; color:#111827; font-weight:bold; {{ $loop->last ? '' : 'border-bottom:1px solid #eef0f3;' }}">{{ $value }}</td>
                </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>

<h2 style="margin:0 0 8px; font-size:20px; line-height:1.3; color:#111827;">{{ $account['isNew'] ? 'Follow your registration' : 'Your registration is in your account' }}</h2>
<p style="margin:0 0 16px; font-size:16px; line-height:1.6; color:#4b5563;">{{ $account['isNew'] ? "Choose a password to see your status and bib number, and to update your details. This link works for {$days} days." : 'Log in to see your status and bib number, and to update your details.' }}</p>
@include('emails.volunteer._button', ['url' => $account['url'], 'label' => $account['label']])
@endsection

@section('footnote')
<p style="margin:0 0 12px;">Didn't register for this race? You can ignore this email. Please don't forward it, because the button opens your account.</p>
@endsection
