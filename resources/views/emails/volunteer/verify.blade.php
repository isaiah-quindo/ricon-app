@extends('emails.volunteer._layout')
@section('title', 'Verify your email')
@section('preview', $isVolunteer ? 'One click, then you can follow your volunteer application.' : 'One click to finish setting up your account.')

@section('content')
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $user->name }}, please confirm that this is your email address.
    {{ $isVolunteer ? 'Then you can follow your volunteer application.' : 'This finishes setting up your RiCON account.' }}</p>

@include('emails.volunteer._button', ['label' => 'Verify My Email'])

<p style="margin:0 0 24px; font-size:15px; line-height:1.6; color:#4b5563;">This link works for {{ $minutes }} minutes. If it expires, log in and we can send you a new one.</p>

<p style="margin:0; padding:20px 0 0; border-top:1px solid #eef0f3; font-size:14px; line-height:1.6; color:#6b7280;">Button not working? Copy this link into your browser:<br>
    <a href="{{ $url }}" style="color:#c2410c; word-break:break-all;">{{ $url }}</a></p>
@endsection

@section('footnote')
<p style="margin:0 0 12px;">Didn't create a RiCON account? You can ignore this email.</p>
@endsection
