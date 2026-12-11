@props([
    'title',
    'action',
    'url',
    'preheader' => null,
])

{{--
    ReviseMy's email look. Mail clients can't read CSS variables, so the
    tokens are written out here: --key #ffc53d, --key-ink, and the neutral
    greys from resources/css/tokens.css (light theme). Keep them in step.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f2f2f2;-webkit-text-size-adjust:100%;">
    @if ($preheader)
        <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f2f2;">
        <tr>
            <td align="center" style="padding:40px 16px;font-family:Figtree,-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif;color:#121212;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:460px;">
                    <tr>
                        <td style="padding:0 4px 20px;">
                            <a href="{{ url('/') }}" style="text-decoration:none;color:#121212;">
                                <img src="{{ \App\Support\BrandAssets::appIconUrl() }}" width="28" height="28" alt="" style="display:inline-block;vertical-align:middle;border:0;border-radius:7px;">
                                <span style="display:inline-block;vertical-align:middle;margin-left:8px;font-size:16px;font-weight:600;letter-spacing:-0.01em;">ReviseMy</span>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#ffffff;border-radius:20px;border:1px solid #e3e3e3;padding:32px;">
                            <h1 style="margin:0 0 10px;font-size:22px;line-height:1.3;font-weight:600;letter-spacing:-0.015em;color:#121212;">{{ $title }}</h1>
                            <div style="margin:0 0 24px;font-size:15px;line-height:1.55;color:#575757;">{{ $slot }}</div>
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="border-radius:999px;background:#ffc53d;">
                                        <a href="{{ $url }}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#161412;text-decoration:none;border-radius:999px;">{{ $action }}</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:24px 0 0;font-size:13px;line-height:1.5;color:#6b6b6b;">Or paste this into your browser:<br><a href="{{ $url }}" style="color:#575757;word-break:break-all;">{{ $url }}</a></p>
                            @isset($note)
                                <p style="margin:20px 0 0;padding-top:20px;border-top:1px solid #ededed;font-size:13px;line-height:1.5;color:#6b6b6b;">{{ $note }}</p>
                            @endisset
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 4px 0;font-size:12px;line-height:1.5;color:#8a8a8a;">
                            Mark it up. Your agent fixes. · <a href="{{ url('/') }}" style="color:#8a8a8a;">revisemy.com</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
