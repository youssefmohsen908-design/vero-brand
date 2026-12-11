@extends('layouts.app')
@section('title', __('messages.about_title').' · Vero')
@section('description', __('messages.about_lead'))
@section('content')
<section class="about-hero">
  <span class="eyebrow">Vero</span>
  <h1>{{ __('messages.about_title') }}</h1>
  <p class="about-lead">{{ __('messages.about_lead') }}</p>
</section>
<section class="section-wrap about-body">
  <div class="about-text">
    <p>{{ __('messages.about_p1') }}</p>
    <p>{{ __('messages.about_p2') }}</p>
    <p>{{ __('messages.about_p3') }}</p>
  </div>
  <ul class="about-values">
    <li><span>01</span><strong>{{ __('messages.about_v1') }}</strong></li>
    <li><span>02</span><strong>{{ __('messages.about_v2') }}</strong></li>
    <li><span>03</span><strong>{{ __('messages.about_v3') }}</strong></li>
  </ul>
  <div class="about-actions">
    <a class="button button-dark" href="{{ route('shop') }}">{{ __('messages.shop_now') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    <a class="button button-ghost" href="{{ route('contact') }}">{{ __('messages.contact') }}</a>
  </div>
</section>
@endsection
