<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Your login link</title>
</head>
<body style="font-family:Arial,sans-serif;color:#1a1a1a;line-height:1.5">
<p>Hello,</p>
<p>Use this link to log in to <?= esc(app_name()) ?> and set a new password. It works once, for <?= esc((string) (setting('Auth.magicLinkLifetime') / MINUTE)) ?> minutes.</p>
<p><a href="<?= url_to('verify-magic-link') ?>?token=<?= esc($token, 'url') ?>" style="display:inline-block;padding:10px 18px;background:#0d6efd;color:#ffffff;text-decoration:none;border-radius:6px">Log in</a></p>
<p style="color:#6c757d;font-size:13px">If you did not ask for this, you can ignore this email: your password has not changed. The request came from <?= esc($ipAddress) ?> on <?= esc($date) ?>.</p>
</body>
</html>
