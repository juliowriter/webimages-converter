<!DOCTYPE html>
<html><head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 24px; color: #1a1a1a;">
  <div style="text-align:center;margin-bottom:24px;">
    <div style="display:inline-block;background:#6366f1;color:#fff;font-weight:bold;padding:8px 16px;border-radius:10px;">tayon · WebImage</div>
  </div>
  <p>{{ __('Hi :name,', ['name' => $name]) }}</p>
  <p>{{ __('We received a request to reset your WebImage password. Click the button below to choose a new one. The link expires in 60 minutes.') }}</p>
  <p style="text-align:center;margin:28px 0;">
    <a href="{{ $url }}" style="background:#6366f1;color:#fff;text-decoration:none;padding:12px 24px;border-radius:999px;display:inline-block;">{{ __('Reset password') }}</a>
  </p>
  <p style="color:#666;font-size:13px;">{{ __("If you didn't ask for this, you can ignore this email.") }}</p>
  <hr style="border:none;border-top:1px solid #e5e5e5;margin:24px 0;">
  <p style="color:#999;font-size:12px;text-align:center;">Tayon · webimage.tayon.app</p>
</body></html>
