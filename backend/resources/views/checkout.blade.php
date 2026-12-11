@extends('layouts.app')
@section('title', __('messages.checkout').' · Vero')
@section('content')
<section class="page-heading">
  <span class="eyebrow">CHECKOUT</span>
  <h1>{{ __('messages.checkout') }}</h1>
  <p>{{ __('messages.checkout_intro') }}</p>
</section>
<section class="section-wrap checkout-grid">
  <form class="form-card" method="POST" action="{{ route('orders.store') }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <label>{{ __('messages.name') }}
      <input name="name" required maxlength="120" autocomplete="name" value="{{ old('name', auth()->user()->name) }}">
    </label>
    <label>{{ __('messages.phone') }}
      <input name="phone" type="tel" required maxlength="30" autocomplete="tel" value="{{ old('phone', auth()->user()->phone) }}">
    </label>
    <label>{{ __('messages.address') }}
      <textarea name="address" required maxlength="500" autocomplete="street-address">{{ old('address', auth()->user()->address) }}</textarea>
    </label>
    <fieldset class="pay-options">
      <legend>{{ __('messages.payment_method') }}</legend>
      @foreach($paymentMethods as $pm)
        <label class="pay-option">
          <input type="radio" name="payment_method" value="{{ $pm->code }}" required @checked(old('payment_method', $paymentMethods->first()?->code) === $pm->code)>
          <span class="pay-option-body">
            <strong>{{ __('messages.pm_'.$pm->code) }}</strong>
            @if($pm->code === 'stripe')<small class="muted">{{ __('messages.pay_option_stripe_sub') }}</small>@endif
            @if($pm->code === 'card')<small class="muted">{{ __('messages.pay_option_paymob_sub') }}</small>@endif
          </span>
          @if($pm->code === 'stripe')<span class="card-brands" aria-hidden="true">VISA · MASTERCARD</span>@endif
        </label>
      @endforeach
    </fieldset>
    @foreach($paymentMethods as $pm)
      @if($pm->account_name || $pm->account_number || $pm->instructions)
        <div class="payment-details" data-method="{{ $pm->code }}" hidden>
          @if($pm->account_name)<p><strong>{{ $pm->account_name }}</strong></p>@endif
          @if($pm->account_number)<p dir="ltr" class="payment-account">{{ $pm->account_number }}</p>@endif
          @if($pm->instructions)<p class="muted">{{ $pm->instructions }}</p>@endif
        </div>
      @endif
    @endforeach
    <div class="payment-details" data-method="card" hidden><p class="muted">{{ __('messages.card_checkout_note') }}</p></div>
    <div class="payment-details" data-method="stripe" hidden><p class="muted">{{ __('messages.stripe_checkout_note') }}</p></div>
    <label id="receipt-field">{{ __('messages.receipt') }}
      <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp,application/pdf">
      <small class="muted">{{ __('messages.receipt_hint') }}</small>
    </label>
    <p class="muted">{{ __('messages.payment_note') }}</p>
    <button class="button button-dark" type="submit" @disabled($blocked)>{{ __('messages.submit_order') }} <i class="fa-solid fa-check" aria-hidden="true"></i></button>
  </form>

  <aside class="summary-card" aria-labelledby="summary-title">
    <h2 id="summary-title">{{ __('messages.order_summary') }}</h2>
    @foreach($rows as $row)
      <div class="summary-line">
        <div>
          <strong>{{ $row['quantity'] }} × {{ $row['product']?->name ?? __('messages.item_removed') }}</strong>
          @if($row['size'] || $row['color'])
            <small class="muted">{{ trim(($row['size'] ? __('messages.pd_size').': '.$row['size'] : '').($row['size'] && $row['color'] ? ' · ' : '').($row['color'] ? __('messages.pd_colour').': '.$row['color'] : '')) }}</small>
          @endif
          @if($row['status'] !== 'ok')
            <small class="cart-issue">{{ $row['status'] === 'limit' ? __('messages.only_n_left', ['n' => $row['stock']]) : __('messages.cart_issue_'.$row['status']) }}</small>
          @endif
        </div>
        <strong>{{ number_format($row['line'], 2) }}</strong>
      </div>
    @endforeach
    @include('partials.order-totals', ['totals' => $totals, 'coupon' => $coupon])
    @if($blocked)<p class="alert alert-error" style="margin-inline:0">{{ __('messages.checkout_blocked') }}</p>@endif
    <a class="reset-link" href="{{ route('cart') }}"><i class="fa-solid fa-pen" aria-hidden="true"></i> {{ __('messages.edit_cart') }}</a>
  </aside>
</section>
<script nonce="{{ $cspNonce ?? '' }}">
  (function(){
    var radios=document.querySelectorAll('input[name=payment_method]');
    if(!radios.length)return;
    function current(){var c=document.querySelector('input[name=payment_method]:checked');return c?c.value:'';}
    function sync(){
      var v=current();
      document.querySelectorAll('.payment-details').forEach(function(el){el.hidden=el.dataset.method!==v;});
      var r=document.getElementById('receipt-field');
      if(r){r.hidden=(v==='card'||v==='stripe');}
    }
    radios.forEach(function(r){r.addEventListener('change',sync);});
    sync();
  })();
</script>
@endsection
