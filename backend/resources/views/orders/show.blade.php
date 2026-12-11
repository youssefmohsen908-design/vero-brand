@extends('layouts.app')
@section('title', $order->order_number.' · Vero')
@section('content')
@php($steps = ['pending','accepted','preparing','ready','completed'])
@php($current = array_search($order->status, $steps, true))
<section class="page-heading">
  <span class="eyebrow">{{ __('messages.order_received') }}</span>
  <h1>{{ $order->order_number }}</h1>
  <p>
    <span class="badge badge-{{ $order->status }}">{{ __('messages.status.'.$order->status) }}</span>
    <span class="badge badge-pay-{{ $order->payment_status }}">{{ __('messages.payment_status.'.$order->payment_status) }}</span>
  </p>
</section>
<section class="section-wrap checkout-grid">
  <div class="form-card">
    @if(in_array($order->status, ['rejected','cancelled'], true))
      <p class="alert alert-error">{{ __('messages.status.'.$order->status) }}</p>
    @else
      <ol class="timeline" aria-label="{{ __('messages.order_progress') }}">
        @foreach($steps as $i => $step)
          <li class="{{ $current !== false && $i <= $current ? 'done' : '' }}">{{ __('messages.status.'.$step) }}</li>
        @endforeach
      </ol>
    @endif
    <p class="muted">{{ __('messages.placed_on') }} {{ $order->created_at->timezone(config('app.timezone'))->format('d M Y, H:i') }}</p>

    @if($order->isOnlinePayment())
      @if($order->payment_needs_review || $order->payment_status === 'payment_review')
        <p class="alert alert-error" role="status">{{ __('messages.payment_review_notice') }}</p>
      @elseif($order->payment_status === 'paid' && ! in_array($order->status, ['cancelled', 'rejected'], true))
        <p class="alert alert-success" style="margin-inline:0" role="status">{{ __('messages.pay_thanks') }}</p>
      @elseif($order->status === 'pending' && in_array($order->payment_status, ['pending_payment','failed'], true))
        <div class="pay-panel">
          <h2>{{ __('messages.pay_card_title') }}</h2>
          <div><span class="muted">{{ __('messages.pay_amount_due') }}</span><div class="pay-amount">{{ number_format($order->total, 2) }} {{ __('messages.egp') }}</div></div>
          @if($order->payment_status === 'failed')<p class="alert alert-error" style="margin-inline:0">{{ __('messages.pay_failed') }}</p>@endif
          <p class="muted">{{ __('messages.pay_secure_note') }}</p>
          <form method="POST" action="{{ $order->payment_method === 'stripe' ? route('orders.stripe.pay', $order) : route('orders.pay', $order) }}">@csrf<button type="submit" class="button button-dark"><i class="fa-regular fa-credit-card" aria-hidden="true"></i> {{ __('messages.pay_now') }}</button></form>
        </div>
        @if($order->payment_status === 'pending_payment' && $order->paymob_intention_at && $order->paymob_intention_at->gt(now()->subMinutes(10)))
          <p class="muted" role="status">{{ __('messages.pay_processing') }}</p>
          <meta http-equiv="refresh" content="8">
        @endif
      @elseif($order->status === 'cancelled')
        <p class="alert alert-error" style="margin-inline:0">{{ __('messages.pay_cancelled') }}</p>
      @endif
    @endif
  </div>
  <aside class="summary-card">
    <h2>{{ __('messages.order_summary') }}</h2>
    @foreach($order->items as $item)
      <div class="summary-row"><span>{{ $item->quantity }} × {{ $item->product_name }}@if($item->selected_size) <small class="muted">({{ __('messages.option_size') }}: {{ $item->selected_size }})</small>@endif @if($item->selected_color) <small class="muted">({{ app()->getLocale()==='ar'?'اللون':'Colour' }}: {{ $item->selected_color }})</small>@endif</span><strong>{{ number_format($item->unit_price * $item->quantity, 2) }}</strong></div>
    @endforeach
    <div class="summary-row total"><span>{{ __('messages.total') }}</span><strong>{{ number_format($order->total, 2) }} {{ __('messages.egp') }}</strong></div>
    <p class="muted">{{ __('messages.payment_method') }}: {{ __('messages.pm_'.$order->payment_method) }}</p>
  </aside>
</section>
@endsection
