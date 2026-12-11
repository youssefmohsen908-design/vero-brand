@extends('layouts.admin')
@section('title', __('admin.reports_title'))
@section('heading', __('admin.reports_title'))
@section('content')
<form class="card form" method="GET" action="{{ route('admin.reports.index') }}" style="max-width:720px">
  <div class="row2">
    <div class="field"><label for="from">{{ __('admin.reports_from') }}</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}"></div>
    <div class="field"><label for="to">{{ __('admin.reports_to') }}</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}"></div>
  </div>
  <div class="form-actions">
    <button class="btn" type="submit"><i class="fa-solid fa-chart-line"></i> {{ __('admin.reports_filter') }}</button>
    <a class="btn" href="{{ route('admin.reports.export', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}"><i class="fa-solid fa-file-csv"></i> {{ __('admin.reports_export') }}</a>
  </div>
</form>

<p class="muted">{{ __('admin.reports_scope') }}</p>

<div class="stats" style="margin-top:16px">
  <div class="stat"><div class="ico ico-brand"><i class="fa-solid fa-receipt"></i></div><div><strong>{{ number_format($summary['orders']) }}</strong><span>{{ __('admin.reports_orders') }}</span></div></div>
  <div class="stat"><div class="ico ico-ok"><i class="fa-solid fa-sack-dollar"></i></div><div><strong>{{ number_format($summary['revenue'], 2) }}</strong><span>{{ __('admin.reports_revenue') }}</span></div></div>
  <div class="stat"><div><strong>{{ number_format($summary['refunded'], 2) }}</strong><span>{{ __('admin.reports_refunds') }}</span></div></div>
  <div class="stat"><div class="ico ico-bad"><i class="fa-solid fa-ban"></i></div><div><strong>{{ number_format($summary['cancelled']) }}</strong><span>{{ __('admin.reports_cancelled') }}</span></div></div>
</div>

<section class="card" style="margin-top:16px">
  <div class="card-head"><h2>{{ __('admin.reports_daily') }}</h2></div>
  @if($daily === [])<p class="muted">{{ __('admin.reports_no_data') }}</p>@else
  <div style="overflow-x:auto"><table class="t" style="width:100%">
    <thead><tr><th>{{ __('admin.reports_date') }}</th><th>{{ __('admin.reports_orders') }}</th><th>{{ __('admin.reports_revenue') }}</th><th>{{ __('admin.reports_refunds') }}</th></tr></thead>
    <tbody>@foreach($daily as $day => $row)<tr><td><bdi dir="ltr">{{ $day }}</bdi></td><td>{{ $row['orders'] ?? 0 }}</td><td>{{ number_format($row['revenue'] ?? 0, 2) }}</td><td>{{ number_format($row['refunded'] ?? 0, 2) }}</td></tr>@endforeach</tbody>
  </table></div>
  @endif
</section>

<div class="grid-2" style="margin-top:16px">
  <section class="card">
    <div class="card-head"><h2>{{ __('admin.reports_by_method') }}</h2></div>
    @forelse($byMethod as $row)
      <p>{{ __('messages.pm_' . $row->payment_method) }}: <strong>{{ $row->cnt }}</strong> | {{ number_format($row->revenue, 2) }}</p>
    @empty
      <p class="muted">{{ __('admin.reports_no_data') }}</p>
    @endforelse
  </section>
  <section class="card">
    <div class="card-head"><h2>{{ __('admin.reports_top') }}</h2></div>
    @forelse($topProducts as $row)
      <p>{{ $row->product_name }}: <strong>{{ $row->qty }}</strong></p>
    @empty
      <p class="muted">{{ __('admin.reports_no_data') }}</p>
    @endforelse
  </section>
</div>

<section class="card" style="margin-top:16px">
  <div class="card-head"><h2>{{ __('admin.reports_stock') }}</h2></div>
  <div style="overflow-x:auto"><table style="width:100%">
    <thead><tr><th>{{ __('admin.reports_product') }}</th><th>{{ __('admin.reports_stock_qty') }}</th><th></th></tr></thead>
    <tbody>@foreach($stock as $p)
      <tr><td>{{ $p->name }}</td><td>{{ $p->stock_quantity }}</td><td>@if($p->stock_quantity <= 5)<span class="badge badge-bad">{{ __('admin.reports_low') }}</span>@endif</td></tr>
    @endforeach</tbody>
  </table></div>
</section>
@endsection
