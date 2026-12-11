@extends('layouts.admin')
@section('title', __('admin.nav_home'))
@section('heading', __('admin.nav_home'))
@section('content')
@php($u = auth()->user())
<div class="stats">
  <div class="stat"><div class="ico ico-brand"><i class="fa-solid fa-receipt"></i></div><div><strong>{{ number_format($ordersCount) }}</strong><span>{{ __('admin.stat_orders', ['n' => $todayOrders]) }}</span></div></div>
  <div class="stat"><div class="ico ico-warn"><i class="fa-solid fa-hourglass-half"></i></div><div><strong>{{ number_format($pendingOrders) }}</strong><span>{{ __('admin.stat_pending') }}</span></div></div>
  <div class="stat"><div class="ico ico-ok"><i class="fa-solid fa-sack-dollar"></i></div><div><strong>{{ number_format($revenue, 2) }}</strong><span>{{ __('admin.stat_revenue') }}</span></div></div>
  <div class="stat"><div class="ico ico-info"><i class="fa-solid fa-tags"></i></div><div><strong>{{ number_format($productsCount) }}</strong><span>{{ __('admin.nav_products') }}</span></div></div>
  <div class="stat"><div class="ico ico-info"><i class="fa-solid fa-users"></i></div><div><strong>{{ number_format($customersCount) }}</strong><span>{{ __('admin.stat_customers') }}</span></div></div>
  <div class="stat"><div class="ico ico-bad"><i class="fa-solid fa-comment-dots"></i></div><div><strong>{{ number_format($openComplaints) }}</strong><span>{{ __('admin.stat_complaints') }}</span></div></div>
</div>

<section class="card" style="margin-bottom:16px">
  <div class="card-head"><h2>{{ __('admin.alerts_title') }}</h2></div>
  <div class="stats">
    @foreach([['failed_payments','alert_failed_payments','ico-bad','fa-credit-card'],['stale_card','alert_stale_card','ico-warn','fa-hourglass-half'],['payment_problems','alert_payment_problems','ico-bad','fa-triangle-exclamation'],['mail_failed','alert_mail_failed','ico-warn','fa-envelope']] as [$key, $label, $tone, $icon])
      <div class="stat"><div class="ico {{ $tone }}"><i class="fa-solid {{ $icon }}"></i></div><div><strong>{{ number_format($alerts[$key]) }}</strong><span>{{ __('admin.' . $label) }}</span></div></div>
    @endforeach
  </div>
</section>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>{{ __('admin.orders_7d') }}</h2></div>
    <div class="chart" role="img" aria-label="{{ __('admin.orders_7d_aria') }}">
      @foreach($chart as $d)
        <div class="bar-col" title="{{ __('admin.chart_tip', ['date' => $d['date'], 'orders' => $d['orders'], 'revenue' => number_format($d['revenue'], 2)]) }}">
          <div class="bar-track"><div class="bar" style="height: {{ max(2, round($d['orders'] / $chartMax * 100)) }}%"></div></div>
          <b>{{ $d['orders'] }}</b><small>{{ $d['label'] }}</small>
        </div>
      @endforeach
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2>{{ __('admin.order_statuses') }}</h2></div>
    <div class="pills" style="flex-direction:column;align-items:stretch">
      @foreach(['pending','accepted','preparing','ready','completed','rejected','cancelled'] as $s)
        <a class="pill" style="display:flex;justify-content:space-between" href="{{ route('admin.orders.index', ['status' => $s]) }}">
          <span>{{ __('messages.status.'.$s) }}</span><b>{{ $statusCounts[$s] ?? 0 }}</b>
        </a>
      @endforeach
    </div>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2>{{ __('admin.latest_orders') }}</h2><a class="btn btn-ghost btn-sm" href="{{ route('admin.orders.index') }}">{{ __('admin.view_all') }}</a></div>
  <div class="table-wrap">
    <table class="t">
      <thead><tr><th>{{ __('admin.order_no') }}</th><th>{{ __('admin.customer') }}</th><th>{{ __('admin.total') }}</th><th>{{ __('admin.status') }}</th><th>{{ __('admin.payment') }}</th><th></th></tr></thead>
      <tbody>
      @forelse($latestOrders as $o)
        <tr>
          <td><b class="ltr">{{ $o->order_number }}</b><br><small class="muted">{{ $o->created_at->timezone(config('app.timezone'))->format('d/m H:i') }}</small></td>
          <td>{{ $o->customer_name }}<br><small class="muted ltr">{{ $o->phone }}</small></td>
          <td><b>{{ number_format($o->total, 2) }}</b> {{ __('admin.egp') }}</td>
          <td><span class="badge b-{{ $o->status }}">{{ __('messages.status.'.$o->status) }}</span></td>
          <td><span class="badge b-{{ $o->payment_status }}">{{ __('messages.payment_status.'.$o->payment_status) }}</span></td>
          <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.orders.show', $o) }}">{{ __('admin.open') }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6" class="empty">{{ __('admin.no_orders') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>

<div class="grid-2e">
  @if($u->hasPermission('complaints.manage'))
  <section class="card">
    <div class="card-head"><h2>{{ __('admin.complaints_followup') }}</h2><a class="btn btn-ghost btn-sm" href="{{ route('admin.complaints.index') }}">{{ __('admin.view_all') }}</a></div>
    @forelse($latestComplaints as $c)
      <a href="{{ route('admin.complaints.show', $c) }}" style="display:block;padding:10px 0;border-bottom:1px solid var(--line)">
        <b>{{ \Illuminate\Support\Str::limit($c->subject, 50) }}</b> <span class="badge b-{{ $c->status }}">{{ __('messages.complaint_status.'.$c->status) }}</span><br>
        <small class="muted">{{ $c->user?->name ?? __('admin.deleted_customer') }} · {{ $c->created_at->diffForHumans() }}</small>
      </a>
    @empty
      <p class="empty">{{ __('admin.no_open_complaints') }}</p>
    @endforelse
  </section>
  @endif

  @if($u->hasPermission('products.manage'))
  <section class="card">
    <div class="card-head"><h2>{{ __('admin.low_stock') }}</h2><a class="btn btn-ghost btn-sm" href="{{ route('admin.products.index') }}">{{ __('admin.nav_products') }}</a></div>
    @forelse($lowStock as $p)
      <a href="{{ route('admin.products.edit', $p) }}" style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--line)">
        <span>{{ $p->name }}</span><span class="badge {{ $p->stock_quantity === 0 ? 'b-bad' : 'b-warn' }}">{{ __('admin.left', ['n' => $p->stock_quantity]) }}</span>
      </a>
    @empty
      <p class="empty">{{ __('admin.no_low_stock') }}</p>
    @endforelse
  </section>
  @endif
</div>
@endsection
