WE RECEIVED YOUR REGISTRATION

Hi {!! $name !!}, thanks for registering. We'll check {!! $checks !!}, which usually takes 2 to 3 days. {!! $organized ? 'Each runner gets an email with their bib number once they are confirmed.' : "We'll email your bib number once you're confirmed." !!}

@foreach($details as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

{!! $account['label'] !!}{!! $account['isNew'] ? " (this link works for {$days} days)" : '' !!}:
{!! $account['url'] !!}

Didn't register for this race? You can ignore this email. Please don't forward it, because the link opens your account.
Questions? Email us at {!! $race->contact_email !!}
