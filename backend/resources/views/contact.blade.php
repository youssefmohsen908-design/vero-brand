@extends('layouts.app')
@section('title', __('messages.contact').' · Vero')
@section('content')
<section class="page-heading">
  <span class="eyebrow">{{ __('messages.contact_eyebrow') }}</span>
  <h1>{{ __('messages.contact') }}</h1>
  <p>{{ __('messages.contact_intro') }}</p>
</section>
<section class="section-wrap">
  @php $c = config('vero.contact'); @endphp
  <div class="form-card">
    <ul class="contact-list">
      @if(!empty($c['phone']))<li><i class="fa-solid fa-phone" aria-hidden="true"></i> <a href="tel:{{ preg_replace('/[^0-9+]/', '', $c['phone']) }}">{{ $c['phone'] }}</a></li>@endif
      @if(!empty($c['whatsapp']))<li><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> {{ $c['whatsapp'] }}</li>@endif
      @if(!empty($c['email']))<li><i class="fa-solid fa-envelope" aria-hidden="true"></i> <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a></li>@endif
      @if(config('vero.opening_hours'))<li><i class="fa-solid fa-clock" aria-hidden="true"></i> {{ __('messages.opening_hours') }}: {{ config('vero.opening_hours') }}</li>@endif
      @if(config('vero.delivery.areas'))<li><i class="fa-solid fa-motorcycle" aria-hidden="true"></i> {{ __('messages.delivery_areas') }}: {{ config('vero.delivery.areas') }}</li>@endif
      @if(!empty($c['address']))<li><i class="fa-solid fa-location-dot" aria-hidden="true"></i> {{ $c['address'] }}</li>@endif
    </ul>
    <a class="button button-dark" href="{{ route('complaints.index') }}">{{ __('messages.complaints') }} →</a>
  </div>
</section>
@endsection
