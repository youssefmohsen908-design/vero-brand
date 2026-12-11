@extends('layouts.admin')
@section('title', __('admin.coupons_title'))
@section('heading', __('admin.coupons_title'))
@section('content')
<form class="card form" method="POST" action="{{ route('admin.coupons.store') }}" style="max-width:760px">
  @csrf
  <div class="row2">
    <div class="field"><label for="code">{{ __('admin.coupon_code') }}</label><input id="code" class="ltr" name="code" required maxlength="40" placeholder="SAVE10" value="{{ old('code') }}"></div>
    <div class="field"><label for="type">{{ __('admin.coupon_type') }}</label>
      <select id="type" name="type" required>
        <option value="percent" @selected(old('type')==='percent')>{{ __('admin.coupon_percent') }}</option>
        <option value="fixed" @selected(old('type')==='fixed')>{{ __('admin.coupon_fixed') }}</option>
      </select>
    </div>
  </div>
  <div class="row2">
    <div class="field"><label for="value">{{ __('admin.coupon_value') }}</label><input id="value" class="ltr" type="number" name="value" min="0.01" step="0.01" required value="{{ old('value') }}"></div>
    <div class="field"><label for="min_subtotal">{{ __('admin.coupon_min_sub') }}</label><input id="min_subtotal" class="ltr" type="number" name="min_subtotal" min="0" step="0.01" value="{{ old('min_subtotal') }}"></div>
  </div>
  <div class="row2">
    <div class="field"><label for="max_uses">{{ __('admin.coupon_max_uses') }}</label><input id="max_uses" class="ltr" type="number" name="max_uses" min="1" step="1" value="{{ old('max_uses') }}" placeholder="∞"></div>
    <div class="field"><label for="ends_at">{{ __('admin.coupon_ends') }}</label><input id="ends_at" class="ltr" type="datetime-local" name="ends_at" value="{{ old('ends_at') }}"></div>
  </div>
  <div class="form-actions"><button class="btn" type="submit"><i class="fa-solid fa-plus"></i> {{ __('admin.coupon_create') }}</button></div>
</form>

<section class="card" style="margin-top:16px">
  <div class="card-head"><h2>{{ __('admin.coupons_title') }}</h2></div>
  @if($coupons->isEmpty())
    <p class="muted">{{ __('admin.coupon_none') }}</p>
  @else
    <div style="overflow-x:auto">
    <table style="width:100%">
      <thead><tr><th>{{ __('admin.coupon_code') }}</th><th>{{ __('admin.coupon_value') }}</th><th>{{ __('admin.coupon_min_sub') }}</th><th>{{ __('admin.coupon_used') }}</th><th>{{ __('admin.coupon_ends') }}</th><th></th></tr></thead>
      <tbody>
        @foreach($coupons as $c)
          <tr>
            <td dir="ltr"><strong>{{ $c->code }}</strong> <span class="badge {{ $c->is_active ? 'badge-ok' : 'badge-bad' }}">{{ $c->is_active ? __('admin.coupon_status_active') : __('admin.coupon_status_off') }}</span></td>
            <td dir="ltr">{{ $c->type === 'percent' ? rtrim(rtrim(number_format($c->value, 2), '0'), '.').'%' : number_format($c->value, 2).' '.__('messages.egp') }}</td>
            <td dir="ltr">{{ $c->min_subtotal !== null ? number_format($c->min_subtotal, 2) : '—' }}</td>
            <td dir="ltr">{{ $c->used_count }} / {{ $c->max_uses ?? __('admin.coupon_no_limit') }}</td>
            <td dir="ltr">{{ $c->ends_at?->format('Y-m-d H:i') ?? __('admin.coupon_no_expiry') }}</td>
            <td>
              <form method="POST" action="{{ route('admin.coupons.toggle', $c) }}">@csrf @method('PATCH')
                <button class="btn btn-ghost btn-sm" type="submit">{{ $c->is_active ? __('admin.coupon_toggle_off') : __('admin.coupon_toggle_on') }}</button>
              </form>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
    </div>
    <div class="pagination-wrap">{{ $coupons->links('pagination::bootstrap-5') }}</div>
  @endif
</section>
@endsection
