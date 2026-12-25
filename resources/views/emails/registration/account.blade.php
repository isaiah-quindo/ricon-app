@extends('emails.volunteer._layout')
@section('title', 'Your account link')
@section('preview', 'See your race status and bib number.')

@section('content')
<p style="margin:0 0 20px; font-size:17px; line-height:1.6; color:#4b5563;">{{ $account['isNew'] ? "Choose a password to see your races, status and bib number. This link works for {$days} days." : 'You already have an account. Log in to see your races, status and bib number.' }}</p>
@include('emails.volunteer._button', ['url' => $account['url'], 'label' => $account['label']])
@endsection

@section('footnote')
<p style="margin:0 0 12px;">Didn't ask for this? You can ignore this email.</p>
@endsection
