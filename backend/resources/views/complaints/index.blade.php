@extends('layouts.app')
@section('title', __('messages.complaints').' · Vero')
@section('content')
<section class="page-heading"><span class="eyebrow">CUSTOMER CARE</span><h1>{{ __('messages.complaints') }}</h1></section>
<section class="section-wrap">
  <form class="form-card" method="POST" action="{{ route('complaints.store') }}">
    @csrf
    @include('partials.human-check')
    <label>{{ __('messages.complaint_subject') }}<input name="subject" required maxlength="150"></label>
    <label>{{ __('messages.complaint_message') }}<textarea name="message" required maxlength="3000"></textarea></label>
    <button class="button button-dark">{{ __('messages.send_message') }}</button>
  </form>
  @foreach($complaints as $c)
    <article class="complaint-item">
      <strong>{{ $c->subject }}</strong>
      <span class="badge">{{ __('messages.complaint_status.'.$c->status) }}</span>
      <p>{{ $c->message }}</p>
      @if($c->admin_reply)
        <p class="complaint-reply"><strong>{{ __('messages.store_reply') }}:</strong> {{ $c->admin_reply }}</p>
      @endif
    </article>
  @endforeach
</section>
@endsection
