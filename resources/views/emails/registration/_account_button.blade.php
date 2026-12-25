{{-- For the approved and rejected emails. $account from RunnerAccountLink::button() --}}
<div style="text-align:center; margin:0 0 24px;">
    <a href="{{ $account['url'] }}" style="display:inline-block; background-color:#ea580c; color:#ffffff; font-size:16px; font-weight:bold; text-decoration:none; padding:14px 28px; border-radius:8px;">{{ $account['label'] }}</a>
    @if($account['isNew'])<p style="text-align:center; font-size:13px; color:#4a5568; margin:10px 0 0;">Choose a password to see your races in one place. The link works for {{ \App\Services\RunnerAccountLink::DAYS }} days. Please don't forward this email.</p>@endif
</div>
