@extends('layouts.app')
@section('title', __('messages.cart').' · Vero')
@section('content')
<section class="page-heading">
  <span class="eyebrow">YOUR ORDER</span>
  <h1>{{ __('messages.cart') }}</h1>
</section>
<section class="section-wrap cart-page">
  <div class="cart-list">
    @forelse($rows as $row)
      <div class="cart-row {{ $row['status'] !== 'ok' ? 'is-issue' : '' }}">
        <a class="cart-thumb" href="{{ $row['product'] ? route('shop.item', $row['product']) : '#' }}" tabindex="-1" aria-hidden="true">
          @if($row['product']?->image_path)<img src="{{ $row['product']->image_url }}" alt="">@else<span class="placeholder-mark">VERO</span>@endif
        </a>
        <div class="cart-info">
          <h3>@if($row['product'])<a href="{{ route('shop.item', $row['product']) }}">{{ $row['product']->name }}</a>@else {{ __('messages.item_removed') }} @endif</h3>
          <span class="muted">{{ number_format($row['unit'], 2) }} {{ __('messages.egp') }}</span>
          @if($row['size'])<small class="cart-color">{{ __('messages.pd_size') }}: {{ $row['size'] }}</small>@endif
          @if($row['color'])<small class="cart-color">{{ __('messages.pd_colour') }}: {{ $row['color'] }}</small>@endif
          @if($row['status'] !== 'ok')
            <p class="cart-issue" role="status">
              @if($row['status'] === 'limit') {{ __('messages.only_n_left', ['n' => $row['stock']]) }}
              @else {{ __('messages.cart_issue_'.$row['status']) }} @endif
            </p>
          @endif
        </div>
        @if($row['status'] !== 'unavailable')
          <form class="qty-form" method="POST" action="{{ route('cart.update', $row['key']) }}">
            @csrf @method('PATCH')
            <label class="visually-hidden" for="qty-{{ $row['key'] }}">{{ __('messages.qty') }}</label>
            <input id="qty-{{ $row['key'] }}" type="number" name="quantity" min="1" max="50" value="{{ $row['quantity'] }}">
            <button class="text-button" type="submit">{{ __('messages.update') }}</button>
          </form>
        @endif
        <strong class="line-total">{{ number_format($row['line'], 2) }}</strong>
        <form method="POST" action="{{ route('cart.remove', $row['key']) }}">
          @csrf @method('DELETE')
          <button class="text-button danger" type="submit">{{ __('messages.remove') }}</button>
        </form>
      </div>
    @empty
      <div class="empty-state">
        <p>{{ __('messages.cart_empty') }}</p>
        <a class="button button-dark" href="{{ route('shop') }}">{{ __('messages.continue_shopping') }}</a>
      </div>
    @endforelse
  </div>

  @if($rows !== [])
    <aside class="summary-card" aria-labelledby="cart-summary-title">
      <h2 id="cart-summary-title">{{ __('messages.order_summary') }}</h2>

      <form class="coupon-form" method="POST" action="{{ route('cart.coupon.apply') }}">
        @csrf
        <label>{{ __('messages.coupon_title') }}
          <span class="coupon-row">
            <input name="code" maxlength="40" value="{{ $coupon ? '' : old('code') }}" placeholder="SAVE10" dir="ltr" autocomplete="off">
            <button class="button button-dark" type="submit">{{ __('messages.coupon_apply') }}</button>
          </span>
        </label>
      </form>
      @if($coupon && ! $couponProblem)
        <p class="coupon-applied">{{ __('messages.coupon_applied') }} <strong dir="ltr">{{ $coupon->code }}</strong></p>
        <form method="POST" action="{{ route('cart.coupon.remove') }}">@csrf @method('DELETE')<button class="text-button danger" type="submit">{{ __('messages.coupon_remove') }}</button></form>
      @elseif($coupon && $couponProblem)
        <p class="alert alert-error" style="margin-inline:0">{{ __($couponProblem) }}</p>
      @endif
      @if($errors->has('coupon'))<p class="alert alert-error" style="margin-inline:0">{{ $errors->first('coupon') }}</p>@endif

      @include('partials.order-totals', ['totals' => $totals, 'coupon' => $coupon])

      @php($blocked = collect($rows)->contains(fn ($r) => $r['status'] !== 'ok'))
      @if($blocked)<p class="alert alert-error" style="margin-inline:0">{{ __('messages.checkout_blocked') }}</p>@endif
      <a class="button button-dark cart-checkout {{ $blocked ? 'is-disabled' : '' }}" href="{{ $blocked ? '#' : route('checkout') }}" @if($blocked) aria-disabled="true" tabindex="-1" @endif>
        {{ __('messages.checkout') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
      </a>
    </aside>
  @endif
</section>
@endsection
