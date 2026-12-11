<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif;color:#000;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;"><tr><td align="center" style="padding:32px 12px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;padding:32px;">
    <tr><td style="font-size:24px;font-weight:800;letter-spacing:.3em;">VERO</td></tr>
    <tr><td style="padding-top:18px;font-size:15px;line-height:1.8;">@yield('body')</td></tr>
  </table>
  <p style="color:#888888;font-size:12px;margin-top:18px;">&copy; {{ date('Y') }} Vero</p>
</td></tr></table>
</body>
</html>
