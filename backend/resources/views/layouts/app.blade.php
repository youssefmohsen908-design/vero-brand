<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="description" content="@yield('description', __('messages.meta_description'))">
<meta name="robots" content="index,follow">
<meta name="theme-color" content="#000000">
<meta property="og:site_name" content="Vero">
<meta property="og:type" content="website">
<meta property="og:title" content="@yield('title', __('messages.brand'))">
<meta property="og:description" content="@yield('description', __('messages.meta_description'))">
<meta property="og:url" content="{{ url()->current() }}">
<link rel="canonical" href="{{ url()->current() }}">
<title>@yield('title', __('messages.brand'))</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
@php
  $cartCount = collect(session('cart', []))->sum(fn ($item) => (int) ($item['quantity'] ?? 0));
  $currentCategory = request()->routeIs('shop') ? request()->route('category') : null;
  $navItems = [
    ['label' => __('messages.nav_about'),  'url' => route('about'),             'active' => request()->routeIs('about')],
    ['label' => __('messages.nav_youth'),  'url' => route('shop', 'youth'),     'active' => $currentCategory === 'youth'],
    ['label' => __('messages.nav_men'),    'url' => route('shop', 'men'),       'active' => $currentCategory === 'men'],
    ['label' => __('messages.nav_women'),  'url' => route('shop', 'women'),     'active' => $currentCategory === 'women'],
    ['label' => __('messages.nav_kids'),   'url' => route('shop', 'kids'),      'active' => $currentCategory === 'kids'],
    ['label' => __('messages.nav_trends'), 'url' => route('shop', 'trends'),    'active' => $currentCategory === 'trends'],
  ];
@endphp
<a class="skip-link" href="#content">{{ __('messages.skip_to_content') }}</a>

{{-- Top bar: the Vero wordmark sits at the very top of every page. --}}
<header class="site-header" id="site-header">
  <div class="header-side header-start">
    <a class="lang-switch" href="{{ route('language.switch', app()->getLocale()==='ar'?'en':'ar') }}" hreflang="{{ app()->getLocale()==='ar'?'en':'ar' }}">{{ app()->getLocale()==='ar'?'EN':'عربي' }}</a>
    <button class="icon-button" id="theme-toggle" type="button" aria-label="{{ __('messages.toggle_theme') }}"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i></button>
  </div>

  <a class="brand" href="{{ route('home') }}" aria-label="Vero">Vero</a>

  <div class="header-side header-end">
    <details class="account-menu" id="account-menu">
      <summary class="icon-button" aria-label="{{ __('messages.account_menu') }}"><i class="fa-regular fa-user" aria-hidden="true"></i></summary>
      <div class="account-pop">
        @auth
          <a href="{{ route('profile.orders') }}">{{ __('messages.track_orders') }}</a>
          <a href="{{ route('profile.show') }}">{{ __('messages.profile') }}</a>
          <a href="{{ route('complaints.index') }}">{{ __('messages.complaints') }}</a>
          @if(auth()->user()->isStaff())<a href="{{ route('admin.dashboard') }}">{{ __('messages.admin') }}</a>@endif
          <form method="POST" action="{{ route('logout') }}" class="logout-form">@csrf<button type="submit">{{ __('messages.logout') }}</button></form>
        @else
          <a href="{{ route('login') }}">{{ __('messages.sign_in') }}</a>
          <a href="{{ route('register') }}">{{ __('messages.create_account') }}</a>
        @endauth
      </div>
    </details>
    <a class="icon-button cart-button" href="{{ route('cart') }}" aria-label="{{ __('messages.cart') }}">
      <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
      @if($cartCount > 0)<span class="cart-count" aria-label="{{ $cartCount }}">{{ $cartCount }}</span>@endif
    </a>
    <button class="icon-button" id="assistant-open" type="button" aria-label="{{ __('messages.assistant') }}"><i class="fa-regular fa-comment-dots" aria-hidden="true"></i></button>
  </div>
</header>

{{-- Home page only: three rotating banners sit directly under the wordmark. --}}
@yield('banner')

{{-- Task bar: About us + the five store sections. --}}
<nav class="taskbar" aria-label="{{ __('messages.categories_nav') }}">
  <div class="taskbar-inner">
    @foreach($navItems as $item)
      <a href="{{ $item['url'] }}" class="{{ $item['active'] ? 'active' : '' }}" @if($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
    @endforeach
  </div>
</nav>

<main id="content" tabindex="-1">
  @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())
    <div class="alert alert-error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
  @endif
  @yield('content')
</main>

<footer class="site-footer">
  <div class="footer-brand">
    <span class="footer-logo">Vero</span>
    <p>{{ __('messages.footer_tagline') }}</p>
  </div>
  <nav class="footer-col" aria-label="{{ __('messages.categories_nav') }}">
    <a href="{{ route('shop', 'youth') }}">{{ __('messages.nav_youth') }}</a>
    <a href="{{ route('shop', 'men') }}">{{ __('messages.nav_men') }}</a>
    <a href="{{ route('shop', 'women') }}">{{ __('messages.nav_women') }}</a>
    <a href="{{ route('shop', 'kids') }}">{{ __('messages.nav_kids') }}</a>
  </nav>
  <nav class="footer-col" aria-label="{{ __('messages.footer_links') }}">
    <a href="{{ route('about') }}">{{ __('messages.nav_about') }}</a>
    <a href="{{ route('contact') }}">{{ __('messages.contact') }}</a>
    <a href="{{ route('complaints.index') }}">{{ __('messages.complaints') }}</a>
    <a href="{{ route('privacy') }}">{{ __('messages.privacy') }}</a>
    <a href="{{ route('terms') }}">{{ __('messages.terms') }}</a>
  </nav>
  <div class="footer-bottom">© {{ date('Y') }} Vero</div>
</footer>

<section class="assistant-panel" id="assistant-panel" hidden aria-label="{{ __('messages.assistant') }}">
  <div class="assistant-head">
    <strong><span class="assistant-logo">Vero</span> · {{ __('messages.assistant') }}</strong>
    <button id="assistant-close" type="button" aria-label="{{ __('messages.close') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
  </div>
  <div id="assistant-messages" class="assistant-messages" aria-live="polite">
    <p class="assistant-bot">{{ __('messages.assistant_intro') }}</p>
  </div>
  <form id="assistant-form" autocomplete="off">
    <input id="assistant-input" required maxlength="1500" placeholder="{{ __('messages.assistant_placeholder') }}" aria-label="{{ __('messages.assistant_placeholder') }}">
    <button type="submit">{{ __('messages.assistant_send') }}</button>
  </form>
</section>
</body>
</html>
