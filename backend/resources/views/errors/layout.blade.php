<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>@yield('code') · Vero</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;background:#000;color:#fff;font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;text-align:center;padding:24px}
  .box{max-width:460px}.code{font-size:72px;font-weight:800;color:#fff;margin:0;line-height:1}
  h1{font-size:22px;margin:16px 0 6px}p{color:#bdbdbd;margin:4px 0}
  a{display:inline-block;margin-top:22px;background:#fff;color:#000;padding:11px 26px;border-radius:0;text-decoration:none;font-weight:700}
</style>
</head>
<body>
<main class="box">
  <p class="code">@yield('code')</p>
  <h1>@yield('title_ar')</h1>
  <p>@yield('text_ar')</p>
  <p dir="ltr" lang="en">@yield('text_en')</p>
  <a href="/">الصفحة الرئيسية · Home</a>
</main>
</body>
</html>
