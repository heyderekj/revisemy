<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:32px 16px;background:#f6f3ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1c1917;">
    <div style="max-width:440px;margin:0 auto;background:#ffffff;border-radius:16px;padding:28px;">
        <p style="margin:0 0 8px;font-size:18px;font-weight:600;">Sign in to ReviseMy</p>
        <p style="margin:0 0 20px;font-size:15px;line-height:1.5;color:#57534e;">This link works once, for the next {{ $minutes }} minutes.</p>
        <a href="{{ $url }}" style="display:inline-block;background:#1c1917;color:#ffffff;text-decoration:none;font-size:15px;font-weight:600;padding:12px 22px;border-radius:999px;">Sign in</a>
        <p style="margin:24px 0 0;font-size:13px;line-height:1.5;color:#78716c;">If you didn’t ask for this, you can ignore it. Nothing changes until the link is opened.</p>
    </div>
</body>
</html>
