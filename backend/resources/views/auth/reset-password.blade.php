@extends('layouts.app')
@section('title', __('messages.em_reset_title').' · Vero')
@section('content')
<section class="section-wrap">
  <div class="form-card auth-card">
    <span class="eyebrow">Vero</span>
    <h1>{{ __('messages.em_reset_title') }}</h1>
    <p class="muted">{{ __('messages.em_reset_intro') }}</p>
    <form method="POST" action="{{ route('password.update.store') }}">
      @csrf
      <label>{{ __('messages.em_email') }}<input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr" value="{{ old('email', $email) }}"></label>
      <label>{{ __('messages.em_code') }}<input class="otp-input" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="12" dir="ltr"></label>
      <label>{{ __('messages.em_new_password') }}<input type="password" name="password" required autocomplete="new-password"><small class="muted">{{ __('messages.password_hint') }}</small></label>
      <label>{{ __('messages.confirm_password') }}<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
      <button class="button button-dark" type="submit">{{ __('messages.em_reset_btn') }}</button>
    </form>
    <p class="muted"><a href="{{ route('login') }}">{{ __('messages.em_back_login') }}</a></p>
  </div>
</section>
@endsection
