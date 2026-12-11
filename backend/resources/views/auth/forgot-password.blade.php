@extends('layouts.app')
@section('title', __('messages.em_forgot_title').' · Vero')
@section('content')
<section class="section-wrap">
  <div class="form-card auth-card">
    <span class="eyebrow">Vero</span>
    <h1>{{ __('messages.em_forgot_title') }}</h1>
    <p class="muted">{{ __('messages.em_forgot_intro') }}</p>
    <form method="POST" action="{{ route('password.email') }}">
      @csrf
      <label>{{ __('messages.em_email') }}<input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr" value="{{ old('email') }}"></label>
      <button class="button button-dark" type="submit">{{ __('messages.em_send_code') }}</button>
    </form>
    <p class="muted"><a href="{{ route('login') }}">{{ __('messages.em_back_login') }}</a></p>
  </div>
</section>
@endsection
