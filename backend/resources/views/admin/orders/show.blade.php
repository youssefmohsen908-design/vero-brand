@extends('layouts.admin')
@section('title', $order->order_number)
@section('heading', __('admin.order_title', ['number' => $order->order_number]))
@section('top-actions')<a class="btn btn-ghost btn-sm" href="{{ route('admin.orders.index') }}">{{ __('admin.all_orders') }}</a>@endsection
@section('content')
@if($order->payment_needs_review)<p class="alert alert-bad" role="status">{{ __('admin.gateway_review') }}</p>@endif

@php($u = auth()->user())
<div class="grid-2">
  <div style="display:grid;gap:22px;align-content:start">
    <section class="card">
      <div class="card-head"><h2>{{ __('admin.order_details') }}</h2>
        <span><span class="badge b-{{ $order->status }}">{{ __('messages.status.'.$order->status) }}</span> <span class="badge b-{{ $order->payment_status }}">{{ __('messages.payment_status.'.$order->payment_status) }}</span></span>
      </div>
      <dl class="kv">
        <dt>{{ __('admin.customer') }}</dt><dd>{{ $order->customer_name }}</dd>
        <dt>{{ __('admin.phone_short') }}</dt><dd class="ltr"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->phone) }}">{{ $order->phone }}</a></dd>
        <dt>{{ __('admin.address') }}</dt><dd>{{ $order->address }}</dd>
        <dt>{{ __('admin.payment_method') }}</dt><dd>{{ __('messages.pm_'.$order->payment_method) }}</dd>
        <dt>{{ __('admin.order_date') }}</dt><dd>{{ $order->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</dd>
        @if($order->paid_at)<dt>{{ __('admin.paid_date') }}</dt><dd>{{ $order->paid_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</dd>@endif
        @if($order->paymob_transaction_id)<dt>{{ __('admin.paymob_txn') }}</dt><dd class="ltr">{{ $order->paymob_transaction_id }}</dd>@endif
        @if($order->receipt_path && $u->hasPermission('receipts.view'))
          <dt>{{ __('admin.transfer_receipt') }}</dt><dd><a class="btn btn-ghost btn-sm" href="{{ route('admin.orders.receipt', $order) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-invoice"></i> {{ __('admin.view_receipt') }}</a></dd>
        @endif
      </dl>
    </section>

    <section class="card">
      <div class="card-head"><h2>{{ __('admin.nav_products') }}</h2></div>
      <div class="table-wrap"><table class="t" style="min-width:0">
        <thead><tr><th>{{ __('admin.product') }}</th><th>{{ __('admin.price') }}</th><th>{{ __('admin.qty') }}</th><th>{{ __('admin.line_total') }}</th></tr></thead>
        <tbody>
        @foreach($order->items as $item)
          <tr><td>{{ $item->product_name }}@if($item->selected_size) <small class="muted">({{ __('messages.option_size') }}: {{ $item->selected_size }})</small>@endif @if($item->selected_color)<small class="muted" style="display:block">{{ app()->getLocale()==='ar'?'اللون':'Colour' }}: {{ $item->selected_color }}</small>@endif</td><td>{{ number_format($item->unit_price, 2) }}</td><td>{{ $item->quantity }}</td><td>{{ number_format($item->unit_price * $item->quantity, 2) }}</td></tr>
        @endforeach
          <tr><td colspan="3"><b>{{ __('admin.total') }}</b></td><td><b>{{ number_format($order->total, 2) }} {{ __('admin.egp') }}</b></td></tr>
        </tbody>
      </table></div>
    </section>
  </div>

  <div style="display:grid;gap:22px;align-content:start">
    @if($u->hasPermission('orders.update'))
    <section class="card">
      <div class="card-head"><h2>{{ __('admin.update_order') }}</h2></div>
      <form class="form" method="POST" action="{{ route('admin.orders.status', $order) }}">
        @csrf @method('PATCH')
        <div class="field">
          <label for="status">{{ __('admin.order_status') }}</label>
          <select id="status" name="status">
            @foreach(array_merge([$order->status], $order->allowedTransitions()) as $s)
              <option value="{{ $s }}" @selected($order->status === $s)>{{ __('messages.status.'.$s) }}</option>
            @endforeach
          </select>
          @if(! $order->allowedTransitions())<small>{{ __('admin.final_state') }}</small>@endif
        </div>
        <div class="field">
          <label for="payment_status">{{ __('admin.payment_status') }}</label>
          <select id="payment_status" name="payment_status" @disabled(!$u->hasPermission('payments.verify') || $order->payment_status === 'paid' || $order->isOnlinePayment())>
            @foreach(array_unique(array_merge([$order->payment_status], ['awaiting_review','paid','rejected'])) as $s)
              <option value="{{ $s }}" @selected($order->payment_status === $s)>{{ __('messages.payment_status.'.$s) }}</option>
            @endforeach
          </select>
          @if(!$u->hasPermission('payments.verify'))<small>{{ __('admin.verify_manager_only') }}</small>@elseif($order->isOnlinePayment())<small>{{ __('admin.card_auto') }}</small>@elseif($order->payment_status === 'paid')<small>{{ __('admin.already_paid') }}</small>@endif
        </div>
        <div class="field"><label for="note">{{ __('admin.note_optional') }}</label><input id="note" name="note" maxlength="500" placeholder="{{ __('admin.note_ph') }}"></div>
        <button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> {{ __('admin.save') }}</button>
      </form>
    </section>
    @endif

    <section class="card">
      <div class="card-head"><h2>{{ __('admin.order_history') }}</h2></div>
      <ul class="tl">
        @foreach($order->histories as $h)
          <li>
            <b>{{ $h->type === 'status' ? __('admin.hist_status') : __('admin.hist_payment') }}:</b>
            @if($h->from_value){{ $h->type === 'status' ? __('messages.status.'.$h->from_value) : __('messages.payment_status.'.$h->from_value) }} {{ app()->getLocale()==='ar'?'←':'→' }}@endif
            {{ $h->type === 'status' ? __('messages.status.'.$h->to_value) : __('messages.payment_status.'.$h->to_value) }}
            <small>{{ $h->created_at->timezone(config('app.timezone'))->format('d/m H:i') }} · {{ $h->user?->name ?? __('admin.system') }}</small>
            @if($h->note)<small>«{{ $h->note }}»</small>@endif
          </li>
        @endforeach
      </ul>
    </section>
  </div>
</div>
@endsection
