@extends('layouts.app')
@section('title', __('messages.profile').' · Vero')
@section('content')
<section class="page-heading">
  <span class="eyebrow">{{ __('messages.account') }}</span>
  <h1>{{ __('messages.profile') }}</h1>
  <p dir="ltr">{{ $user->phone }}</p>
</section>
<section class="section-wrap account-grid">
  <form class="form-card" method="POST" action="{{ route('profile.update') }}">
    @csrf @method('PATCH')
    <h2>{{ __('messages.edit_profile') }}</h2>
    @if (! $user->isStaff())
    <label>{{ __('messages.name') }}<input name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></label>
    <label>{{ __('messages.phone') }}<input name="phone" type="tel" required value="{{ old('phone', $user->phone) }}" maxlength="30"></label>
    <label>{{ __('messages.em_email') }}<input name="email" type="email" maxlength="190" dir="ltr" value="{{ old('email', $user->email) }}"><small class="muted">{{ __('messages.profile_email_pending') }}</small></label>
    <label>{{ __('messages.confirm_password') }}<input type="password" name="current_password" autocomplete="current-password"></label>
    @else
    <input type="hidden" name="name" value="{{ $user->name }}">
    <input type="hidden" name="phone" value="{{ $user->phone }}">
    @endif
    <label>{{ __('messages.address') }}<textarea name="address" maxlength="500">{{ old('address', $user->address) }}</textarea></label>
    <button class="button button-dark" type="submit">{{ __('messages.save_profile') }}</button>
  </form>

  @if (session('pending_profile_email.email'))
  <form class="form-card" method="POST" action="{{ route('profile.email.verify') }}">
    @csrf
    <h2>{{ __('messages.profile_email_pending') }}</h2>
    <p dir="ltr">{{ session('pending_profile_email.email') }}</p>
    <label>{{ __('messages.em_code') }}<input name="code" required maxlength="6" inputmode="numeric" autocomplete="one-time-code"></label>
    <label>{{ __('messages.confirm_password') }}<input type="password" name="current_password" required autocomplete="current-password"></label>
    <button class="button button-dark" type="submit">{{ __('messages.save_profile') }}</button>
  </form>
  @endif

  <div class="form-card">
    <h2>{{ __('messages.shortcuts') }}</h2>
    <a class="reset-link" href="{{ route('profile.orders') }}"><i class="fa-solid fa-receipt" aria-hidden="true"></i> {{ __('messages.track_orders') }}</a>
    <a class="reset-link" href="{{ route('complaints.index') }}"><i class="fa-solid fa-comment-dots" aria-hidden="true"></i> {{ __('messages.complaints') }}</a>
  </div>

  <form class="form-card danger-zone" method="POST" action="{{ route('profile.destroy') }}">
    @csrf @method('DELETE')
    <h2>{{ __('messages.delete_account') }}</h2>
    <p class="muted">{{ __('messages.delete_account_warning') }}</p>
    <label>{{ __('messages.confirm_password') }}<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="button button-danger" type="submit">{{ __('messages.delete_account') }}</button>
  </form>
</section>
@endsection
