@extends('layouts.admin')
@section('title', __('admin.nav_payments'))
@section('heading', __('admin.nav_payments'))
@section('content')
@php($blocked = \App\Models\PaymentMethod::blockedCodes())
@php($icons = ['cod' => 'fa-money-bill-wave', 'iban' => 'fa-building-columns', 'instapay' => 'fa-bolt', 'wallet' => 'fa-wallet', 'paypal' => 'fa-paypal', 'card' => 'fa-credit-card', 'stripe' => 'fa-credit-card'])
@php($labels = ['iban' => [__('admin.pay_holder'), __('admin.pay_iban')], 'instapay' => [__('admin.pay_holder'), __('admin.pay_instapay')], 'wallet' => [__('admin.pay_wallet_holder'), __('admin.pay_wallet_number')], 'paypal' => [__('admin.name'), __('admin.pay_paypal')]])
<p class="muted">{{ __('admin.pay_intro') }}</p>
<div class="alert alert-ok" style="background:var(--warn-soft);color:var(--warn);border-color:transparent"><i class="fa-solid fa-circle-info"></i><span>{{ __('admin.pay_verify_note') }}</span></div>

<form class="form" method="POST" action="{{ route('admin.payments.update') }}">
  @csrf @method('PUT')
  @foreach($methods as $m)
    @php($k = 'methods.'.$m->code)
    <section class="pay-card">
      <header>
        <strong><i class="{{ $m->code === 'paypal' ? 'fa-brands' : 'fa-solid' }} {{ $icons[$m->code] ?? 'fa-credit-card' }}"></i> {{ __('messages.pm_'.$m->code) }}</strong>
        <label class="check"><span class="switch"><input type="checkbox" name="methods[{{ $m->code }}][is_enabled]" value="1" @checked(old('methods') ? !empty(old($k.'.is_enabled')) : $m->is_enabled) @disabled(in_array($m->code, $blocked, true))><span></span></span> {{ __('admin.enabled') }}@if(in_array($m->code, $blocked, true)) <small class="muted">({{ $m->code === 'card' ? __('admin.unavail_card') : __('admin.unavail_online') }})</small>@endif</label>
      </header>
      @if(! in_array($m->code, ['cod', 'card', 'stripe'], true))
        <div class="row2">
          <div class="field"><label>{{ $labels[$m->code][0] ?? __('admin.pay_account_name') }}</label><input name="methods[{{ $m->code }}][account_name]" maxlength="150" value="{{ old($k.'.account_name', $m->account_name) }}"></div>
          <div class="field"><label>{{ $labels[$m->code][1] ?? __('admin.pay_account_number') }}</label><input class="ltr" name="methods[{{ $m->code }}][account_number]" maxlength="255" value="{{ old($k.'.account_number', $m->account_number) }}"></div>
        </div>
      @endif
      <div class="field"><label>{{ __('admin.pay_instructions') }}</label><textarea name="methods[{{ $m->code }}][instructions]" maxlength="1000" style="min-height:70px" placeholder="{{ $m->code === 'cod' ? __('admin.pay_ph_cod') : __('admin.pay_ph_transfer') }}">{{ old($k.'.instructions', $m->instructions) }}</textarea></div>
      @if(in_array($m->code, config('vero.receipt_required_methods'), true))<small class="muted"><i class="fa-solid fa-paperclip"></i> {{ __('admin.receipt_required') }}</small>@endif
    </section>
  @endforeach
  <div class="form-actions"><button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> {{ __('admin.save_payments') }}</button></div>
</form>
@endsection
