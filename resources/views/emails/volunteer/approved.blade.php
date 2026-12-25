@extends('emails.volunteer._layout')
@section('title', "You're now a RiCON volunteer")
@section('preview', "We'll email you when we need volunteers for a race.")

@section('content')
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $application->full_name }}, good news. We approved your application. Welcome to the crew.</p>

<h2 style="margin:0 0 8px; font-size:20px; line-height:1.3; color:#111827;">What happens next</h2>
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">We'll email you when we need volunteers for a race. You can then choose the roles and hours that suit you.</p>

@if($application->user_id)
@include('emails.volunteer._button', ['url' => route('volunteer.dashboard'), 'label' => 'Go to My Volunteer Page'])
@endif

<p style="margin:0; font-size:16px; line-height:1.6; color:#4b5563;">Thank you for being part of the village.</p>
@endsection
