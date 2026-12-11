@extends('layouts.app')
@section('title', __('messages.track_orders').' · Vero')
@section('content')
<section class="page-heading">
  <span class="eyebrow">{{ __('messages.account') }}</span>
  <h1>{{ __('messages.track_orders') }}</h1>
</section>
<section class="section-wrap">
  <div class="order-list">
    @forelse($orders as $order)
      <a class="order-row" href="{{ route('orders.show', $order) }}">
        <div>
          <strong>{{ $order->order_number }}</strong>
          <span class="muted">{{ $order->created_at->timezone(config('app.timezone'))->format('d M Y, H:i') }}</span>
        </div>
        <span class="badge badge-{{ $order->status }}">{{ __('messages.status.'.$order->status) }}</span>
        <strong>{{ number_format($order->total, 2) }} {{ __('messages.egp') }}</strong>
        <i class="fa-solid fa-chevron-{{ app()->getLocale()==='ar' ? 'left' : 'right' }}" aria-hidden="true"></i>
      </a>
    @empty
      <div class="empty-state">
        <p>{{ __('messages.no_orders') }}</p>
        <a class="button button-dark" href="{{ route('shop') }}">{{ __('messages.open_shop') }}</a>
      </div>
    @endforelse
  </div>
  <div class="pagination-wrap">{{ $orders->links('pagination::bootstrap-5') }}</div>
</section>
@endsection
