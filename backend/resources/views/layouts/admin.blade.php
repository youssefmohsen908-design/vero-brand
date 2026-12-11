<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#000000">
<title>@yield('title', __('admin.panel')) · Vero</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
@vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
@php($u = auth()->user())
<div class="shell">
  <aside class="sidebar" id="sidebar" aria-label="{{ __('admin.nav_main') }}">
    <a class="side-brand" href="{{ route('admin.dashboard') }}"><span><span class="wordmark">Vero</span><small>{{ __('admin.panel') }}</small></span></a>

    <a class="side-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><i class="fa-solid fa-chart-line"></i> {{ __('admin.nav_home') }}</a>

    @if($u->hasPermission('orders.view'))
      <a class="side-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}" href="{{ route('admin.orders.index') }}"><i class="fa-solid fa-receipt"></i> {{ __('admin.nav_orders') }} @if($navPending)<span class="count">{{ $navPending }}</span>@endif</a>
    @endif
    @if($u->hasPermission('complaints.manage'))
      <a class="side-link {{ request()->routeIs('admin.complaints.*') ? 'active' : '' }}" href="{{ route('admin.complaints.index') }}"><i class="fa-solid fa-comment-dots"></i> {{ __('admin.nav_complaints') }} @if($navComplaints)<span class="count">{{ $navComplaints }}</span>@endif</a>
    @endif

    <div class="side-label">{{ __('admin.nav_content') }}</div>
    @if($u->hasPermission('products.manage'))
      <a class="side-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}" href="{{ route('admin.products.index') }}"><i class="fa-solid fa-tags"></i> {{ __('admin.nav_products') }}</a>
    @endif
    @if($u->hasPermission('categories.manage'))
      <a class="side-link {{ request()->routeIs('admin.categories.*') ? 'active' : '' }}" href="{{ route('admin.categories.index') }}"><i class="fa-solid fa-layer-group"></i> {{ __('admin.nav_categories') }}</a>
    @endif
    @if($u->hasPermission('banners.manage'))
      <a class="side-link {{ request()->routeIs('admin.banners.*') ? 'active' : '' }}" href="{{ route('admin.banners.index') }}"><i class="fa-solid fa-images"></i> {{ __('admin.nav_banners') }}</a>
    @endif

    @if($u->hasPermission('payments.settings') || $u->hasPermission('activity.view'))
      <div class="side-label">{{ __('admin.nav_settings') }}</div>
    @endif
    @if($u->hasPermission('payments.settings'))
      <a class="side-link {{ request()->routeIs('admin.payments.*') ? 'active' : '' }}" href="{{ route('admin.payments.edit') }}"><i class="fa-solid fa-credit-card"></i> {{ __('admin.nav_payments') }}</a>
      <a class="side-link {{ request()->routeIs('admin.mail.*') ? 'active' : '' }}" href="{{ route('admin.mail.edit') }}"><i class="fa-solid fa-envelope"></i> {{ __('admin.nav_mail') }}</a>
@if(auth()->user()->hasPermission('reports.view'))
      <a class="side-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}"><i class="fa-solid fa-chart-column"></i> {{ __('admin.nav_reports') }}</a>
@endif
@if(auth()->user()->hasPermission('coupons.manage'))
      <a class="side-link {{ request()->routeIs('admin.coupons.*') ? 'active' : '' }}" href="{{ route('admin.coupons.index') }}"><i class="fa-solid fa-ticket"></i> {{ __('admin.nav_coupons') }}</a>
      @endif
    @endif
    @if($u->hasPermission('activity.view'))
      <a class="side-link {{ request()->routeIs('admin.activity') ? 'active' : '' }}" href="{{ route('admin.activity') }}"><i class="fa-solid fa-clock-rotate-left"></i> {{ __('admin.nav_activity') }}</a>
    @endif

    <div class="side-foot">
      <div class="side-user"><strong>{{ $u->name }}</strong><span class="ltr">{{ $u->phone }}</span></div>
      <a class="side-link {{ request()->routeIs('admin.password.*') ? 'active' : '' }}" href="{{ route('admin.password.edit') }}"><i class="fa-solid fa-key"></i> {{ __('admin.nav_password') }}</a>
      <a class="side-link" href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> {{ __('admin.nav_view_site') }}</a>
      <form method="POST" action="{{ route('admin.logout') }}">@csrf
        <button class="side-link danger" type="submit"><i class="fa-solid fa-right-from-bracket"></i> {{ __('admin.nav_logout') }}</button>
      </form>
    </div>
  </aside>
  <div class="scrim" aria-hidden="true"></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-btn" id="admin-menu" type="button" aria-label="{{ __('admin.open_menu') }}" aria-controls="sidebar"><i class="fa-solid fa-bars"></i></button>
      <h1>@yield('heading', __('admin.panel'))</h1>
      @yield('top-actions')
      <a class="icon-btn lang-btn" href="{{ route('language.switch', app()->getLocale()==='ar'?'en':'ar') }}" hreflang="{{ app()->getLocale()==='ar'?'en':'ar' }}" lang="{{ app()->getLocale()==='ar'?'en':'ar' }}" aria-label="{{ __('admin.switch_language') }}">{{ app()->getLocale()==='ar'?'English':'العربية' }}</a>
      <button class="icon-btn" id="admin-theme" type="button" aria-label="{{ __('admin.toggle_theme') }}"><i class="fa-solid fa-circle-half-stroke"></i></button>
    </header>

    <main class="content">
      @if(session('success'))<div class="alert alert-ok" role="status"><i class="fa-solid fa-circle-check"></i><span>{{ session('success') }}</span></div>@endif
      @if($errors->any())
        <div class="alert alert-bad" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>
      @endif
      @yield('content')
    </main>
  </div>
</div>
<script nonce="{{ $cspNonce ?? '' }}">
// CSP forbids inline event attributes, so behaviour is attached here by data attribute.
document.addEventListener('change', function (e) {
  var t = e.target;
  if (t && t.matches && t.matches('[data-autosubmit]') && t.form) { t.form.submit(); }
});
document.addEventListener('click', function (e) {
  var t = e.target;
  if (t && t.matches && t.matches('[data-select]') && t.select) { t.select(); }
});
</script>
</body>
</html>
