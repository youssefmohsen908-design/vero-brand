@extends('layouts.admin')
@section('title', __('admin.nav_orders'))
@section('heading', __('admin.nav_orders'))
@section('content')
<div class="pills">
  <a class="pill {{ request('status') ? '' : 'active' }}" href="{{ route('admin.orders.index') }}">{{ __('admin.all') }}</a>
  @foreach(['pending','accepted','preparing','ready','completed','rejected','cancelled'] as $s)
    <a class="pill {{ request('status') === $s ? 'active' : '' }}" href="{{ route('admin.orders.index', ['status' => $s]) }}">{{ __('messages.status.'.$s) }} ({{ $statusCounts[$s] ?? 0 }})</a>
  @endforeach
</div>

<section class="card">
  <form class="filters" method="GET" action="{{ route('admin.orders.index') }}" style="margin-bottom:16px">
    @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('admin.order_search_ph') }}" maxlength="100" style="flex:1;min-width:220px">
    <select name="payment_status" aria-label="{{ __('admin.payment_status') }}">
      <option value="">{{ __('admin.all_payment_statuses') }}</option>
      @foreach(['awaiting_review','pending_payment','paid','failed','refunded','partially_refunded','payment_review','rejected'] as $s)<option value="{{ $s }}" @selected(request('payment_status')===$s)>{{ __('messages.payment_status.'.$s) }}</option>@endforeach
    </select>
    <label class="check"><input type="checkbox" name="needs_review" value="1" @checked(request()->boolean('needs_review'))> {{ __('messages.payment_status.payment_review') }}</label>
    <button class="btn" type="submit"><i class="fa-solid fa-magnifying-glass"></i> {{ __('admin.search') }}</button>
  </form>

  <div class="table-wrap">
    <table class="t">
      <thead><tr><th>{{ __('admin.order_no') }}</th><th>{{ __('admin.customer') }}</th><th>{{ __('admin.total') }}</th><th>{{ __('admin.payment_method') }}</th><th>{{ __('admin.order_status') }}</th><th>{{ __('admin.payment_status') }}</th><th></th></tr></thead>
      <tbody>
      @forelse($orders as $o)
        <tr>
          <td><b class="ltr">{{ $o->order_number }}</b><br><small class="muted">{{ $o->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</small></td>
          <td>{{ $o->customer_name }}<br><small class="muted ltr">{{ $o->phone }}</small></td>
          <td><b>{{ number_format($o->total, 2) }}</b> {{ __('admin.egp') }}</td>
          <td>{{ __('messages.pm_'.$o->payment_method) }}@if($o->receipt_path) <i class="fa-solid fa-paperclip muted" title="{{ __('admin.has_receipt') }}"></i>@endif</td>
          <td><span class="badge b-{{ $o->status }}">{{ __('messages.status.'.$o->status) }}</span></td>
          <td><span class="badge b-{{ $o->payment_status }}">{{ __('messages.payment_status.'.$o->payment_status) }}</span> @if($o->payment_needs_review && $o->payment_status !== 'payment_review')<small>{{ __('messages.payment_status.payment_review') }}</small>@endif</td>
          <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.orders.show', $o) }}">{{ __('admin.details') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">{{ __('admin.no_matching_orders') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  {{ $orders->links('admin.partials.pager') }}
</section>
@endsection
