@extends('layouts.app')
@section('title', __('messages.sign_in').' · Vero')
@section('content')
<section class="section-wrap">
  <div class="form-card auth-card">
    <span class="eyebrow">Vero</span>
    <h1>{{ __('messages.sign_in') }}</h1>
    <form method="POST" action="{{ route('login') }}">
      @csrf
      <label>{{ __('messages.name') }}<input name="name" required maxlength="120" autocomplete="name" value="{{ old('name') }}"></label>
      <label>{{ __('messages.phone') }}<input type="tel" name="phone" required maxlength="30" inputmode="tel" autocomplete="tel" dir="ltr" value="{{ old('phone') }}"></label>
      <label>{{ __('messages.password') }}<input type="password" name="password" required autocomplete="current-password"></label>
      <p><a href="{{ route('password.request') }}">{{ __('messages.em_forgot') }}</a></p>
      <label class="inline"><input type="checkbox" name="remember"> {{ __('messages.remember_me') }}</label>
      <button class="button button-dark" type="submit">{{ __('messages.sign_in') }}</button>
    </form>
    <p class="muted">{{ __('messages.no_account') }} <a href="{{ route('register') }}">{{ __('messages.create_account') }}</a></p>
  </div>
</section>
@endsection
