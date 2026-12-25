@extends('emails.volunteer._layout')
@section('title', "We need volunteers for {$race->name}")
@section('preview', "Tell us the roles you'd like and when you're free.")

@section('content')
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Hi {{ $application->full_name }}, we're looking for people to help at {{ $race->name }}.</p>
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;"><strong style="color:#111827;">Race dates:</strong> {{ $race->dateLabel() }}{{ $race->location ? ', ' . $race->location : '' }}</p>
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">Tell us the roles you'd like and when you're free. We'll email you once we've planned the roles.</p>

@include('emails.volunteer._button', ['url' => route('volunteer.offer.edit', $race), 'label' => 'Offer to Help'])

<p style="margin:0; font-size:16px; line-height:1.6; color:#4b5563;">Can't make it this time? You don't need to do anything.</p>
@endsection
