@extends('emails.volunteer._layout')
@section('title', 'Thank you for applying')
@section('preview', 'An update on your volunteer application.')

@section('content')
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $application->full_name }}, thank you for applying to volunteer with RiCON. We can't add you to our volunteer crew this time.</p>

@if($application->decision_note)
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">{!! nl2br(e($application->decision_note)) !!}</p>
@endif

<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">You're welcome to apply again later, especially if your experience or training has changed.</p>

@include('emails.volunteer._button', ['url' => route('volunteer.index'), 'label' => 'See Volunteer Roles'])

<p style="margin:0; font-size:16px; line-height:1.6; color:#4b5563;">Thank you for being part of the village.</p>
@endsection
