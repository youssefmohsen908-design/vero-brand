<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex,nofollow">
<title>{{ __('admin.login_title') }} · Vero</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
@vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
<div class="login-page">
  <section class="login-art" aria-hidden="true">
    <div class="logo">Vero</div>
    <div>
      <h2>{{ __('admin.login_welcome') }}</h2>
      <p>{{ __('admin.login_tagline') }}</p>
      <ul>
        <li><i class="fa-solid fa-check"></i> {{ __('admin.login_f1') }}</li>
        <li><i class="fa-solid fa-check"></i> {{ __('admin.login_f2') }}</li>
        <li><i class="fa-solid fa-check"></i> {{ __('admin.login_f3') }}</li>
      </ul>
    </div>
    <small>© {{ date('Y') }} Vero</small>
  </section>

  <section class="login-form-wrap">
    <div class="login-box">
      <p class="muted small" style="text-align:end;margin:0"><a class="lang-link" href="{{ route('language.switch', app()->getLocale()==='ar'?'en':'ar') }}" hreflang="{{ app()->getLocale()==='ar'?'en':'ar' }}" aria-label="{{ __('admin.switch_language') }}"><i class="fa-solid fa-language"></i> {{ app()->getLocale()==='ar'?'EN':'عربي' }}</a></p>
      <div>
        <h1>{{ __('admin.code_heading') }}</h1>
        <p class="muted">{{ \App\Support\EmailCodes::transport(\App\Support\EmailCodes::LOGIN) === 'local_log' ? __('messages.em_local_delivery') : __('admin.code_intro', ['email' => $email]) }}</p>
      </div>

      @if(session('success'))<div class="alert alert-ok" role="status"><i class="fa-solid fa-circle-check"></i><span>{{ session('success') }}</span></div>@endif
      @if($errors->any())
        <div class="alert alert-bad" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>
      @endif

      <form class="form" method="POST" action="{{ route('admin.login.verify.store') }}">
        @csrf
        <div class="field">
          <label for="code">{{ __('admin.code_label') }}</label>
          <input id="code" class="ltr" type="text" name="code" required maxlength="6" inputmode="numeric" autocomplete="one-time-code" autofocus dir="ltr">
        </div>
        <button class="btn btn-block" type="submit"><i class="fa-solid fa-right-to-bracket"></i> {{ __('admin.code_btn') }}</button>
      </form>
      <form class="form" method="POST" action="{{ route('admin.login.verify.resend') }}">
        @csrf
        <button class="btn btn-block" type="submit">{{ __('admin.code_resend') }}</button>
      </form>
      <p class="muted small"><a href="{{ route('home') }}">{{ __('admin.back_to_site') }}</a></p>
    </div>
  </section>
</div>
</body>
</html>
