{{-- Email apps ignore most CSS, so this uses tables and inline styles on purpose. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title')</title>
    <style>
        @media (max-width: 600px) {
            .outer { padding: 16px 12px !important; }
            .card { padding: 28px 24px !important; }
            .button a { display: block !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f3f4f6;">
    {{-- Shown next to the subject in the inbox --}}
    <div style="display:none; max-height:0; overflow:hidden; opacity:0;">@yield('preview')</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f4f6;">
        <tr>
            <td class="outer" align="center" style="padding:40px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px; font-family:Figtree, 'Helvetica Neue', Helvetica, Arial, sans-serif;">
                    <tr>
                        <td style="padding:0 0 24px;">
                            <img src="{{ $message->embed(public_path('images/email/ricon-logo.png')) }}" width="136" height="36" alt="RiCON" style="display:block; border:0; color:#111827; font-size:24px; font-weight:bold;">
                        </td>
                    </tr>
                    <tr>
                        <td class="card" style="background-color:#ffffff; border:1px solid #e5e7eb; border-radius:16px; padding:40px;">
                            <h1 style="margin:0 0 16px; font-size:28px; line-height:1.25; font-weight:bold; color:#111827;">@yield('title')</h1>
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 0 0; font-size:14px; line-height:1.6; color:#6b7280;">
                            @yield('footnote')
                            <p style="margin:0;">Questions? Email us at <a href="mailto:@yield('contact', 'partnership@ricon.ph')" style="color:#c2410c;">@yield('contact', 'partnership@ricon.ph')</a></p>
                            <p style="margin:4px 0 0;">&copy; {{ date('Y') }} RiCON</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
