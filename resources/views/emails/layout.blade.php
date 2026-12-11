{{--
    The frame every ReviseMy email shares. Mail clients ignore stylesheets and
    CSS variables, so the colours are written out here, once, as the hex of
    the tokens in resources/css/tokens.css: --key, --key-ink, --n-900,
    --n-500 and the warm desk.

    Expects: $preheader, $heading, $actionUrl, $actionLabel, and a $slot body.
    An optional $note sits under the button.
--}}
@php
    $key = '#ffc53d';
    $keyInk = '#151412';
    $ink = '#121212';
    $muted = '#6b6b6b';
    $desk = '#f4f1ea';
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Helvetica,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light only">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $desk }};-webkit-text-size-adjust:100%;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $preheader }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:{{ $desk }};">
        <tr>
            <td align="center" style="padding:40px 16px 32px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:460px;">
                    <tr>
                        <td style="padding:0 4px 20px;">
                            <a href="{{ url('/') }}" style="text-decoration:none;color:{{ $ink }};font-family:{{ $font }};font-size:16px;font-weight:600;letter-spacing:-0.01em;">
                                <img src="{{ \App\Support\BrandAssets::appIconUrl() }}" width="28" height="28" alt="" style="display:inline-block;vertical-align:middle;border:0;border-radius:8px;margin-right:8px;">
                                <span style="vertical-align:middle;">ReviseMy</span>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#ffffff;border-radius:24px;padding:32px 28px 28px;font-family:{{ $font }};color:{{ $ink }};box-shadow:0 1px 2px rgba(0,0,0,0.06);">
                            <h1 style="margin:0 0 10px;font-size:22px;line-height:1.3;font-weight:600;letter-spacing:-0.02em;color:{{ $ink }};">{{ $heading }}</h1>
                            <div style="margin:0 0 24px;font-size:15px;line-height:1.55;color:{{ $muted }};">{{ $slot }}</div>

                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                                <tr>
                                    <td align="center" style="border-radius:999px;background:{{ $key }};">
                                        <a href="{{ $actionUrl }}" style="display:block;padding:14px 24px;font-family:{{ $font }};font-size:15px;font-weight:600;line-height:1;color:{{ $keyInk }};text-decoration:none;border-radius:999px;">{{ $actionLabel }}</a>
                                    </td>
                                </tr>
                            </table>

                            @isset($note)
                                <p style="margin:20px 0 0;font-size:13px;line-height:1.5;color:{{ $muted }};">{{ $note }}</p>
                            @endisset

                            <div style="margin:24px 0 0;padding:14px 16px;border-radius:14px;background:#f6f5f1;font-size:12px;line-height:1.5;color:{{ $muted }};">
                                Button not working? Paste this into your browser:<br>
                                <a href="{{ $actionUrl }}" style="color:{{ $ink }};word-break:break-all;">{{ $actionUrl }}</a>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 4px 0;font-family:{{ $font }};font-size:12px;line-height:1.5;color:{{ $muted }};text-align:center;">
                            ReviseMy, visual feedback for your agent.<br>
                            <a href="{{ url('/') }}" style="color:{{ $muted }};">{{ parse_url(url('/'), PHP_URL_HOST) }}</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
