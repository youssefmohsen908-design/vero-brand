@extends('layouts.app')
@section('title', __('messages.em_lock_title').' · Vero')
@section('content')
<section class="section-wrap">
  <div class="form-card auth-card">
    <span class="eyebrow">Vero</span>
    <h1>{{ __('messages.em_lock_title') }}</h1>
    @if($locked)
      <p class="muted">{{ __('messages.em_lock_done') }}</p>
      <p><a class="button button-dark" href="{{ route('password.request') }}">{{ __('messages.em_recover') }}</a></p>
    @else
      <p class="muted">{{ __('messages.em_lock_intro') }}</p>
      <form method="POST" action="{{ route('account.lock.store', request()->query()) }}">
        @csrf
        <button class="button button-danger" type="submit">{{ __('messages.em_lock_btn') }}</button>
      </form>
    @endif
  </div>
</section>
@endsection
