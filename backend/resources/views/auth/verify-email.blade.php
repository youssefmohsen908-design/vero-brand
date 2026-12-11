@extends('layouts.app')
@section('title', __('messages.em_verify_title').' · Vero')
@section('content')
<section class="section-wrap">
  <div class="form-card auth-card">
    <span class="eyebrow">Vero</span>
    <h1>{{ __('messages.em_verify_title') }}</h1>
    <p class="muted">{{ \App\Support\EmailCodes::transport(\App\Support\EmailCodes::VERIFY) === 'local_log' ? __('messages.em_local_delivery') : __('messages.em_verify_intro', ['email' => $email]) }}</p>
    <form method="POST" action="{{ route('verify.store') }}">
      @csrf
      <label>{{ __('messages.em_code') }}<input class="otp-input" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr"></label>
      <button class="button button-dark" type="submit">{{ __('messages.em_verify_btn') }}</button>
    </form>
    <form method="POST" action="{{ route('verify.resend') }}">
      @csrf
      <button class="button button-ghost" type="submit">{{ __('messages.em_resend') }}</button>
    </form>
  </div>
</section>
@endsection
