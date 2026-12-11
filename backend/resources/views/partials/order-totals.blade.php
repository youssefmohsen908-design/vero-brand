<div class="totals-block">
  <div class="summary-row"><span>{{ __('messages.subtotal') }}</span><strong>{{ number_format($totals['subtotal'], 2) }} {{ __('messages.egp') }}</strong></div>
  @if($totals['discount'] > 0)
    <div class="summary-row discount"><span>{{ __('messages.discount') }}@if($coupon) ({{ $coupon->code }})@endif</span><strong>− {{ number_format($totals['discount'], 2) }} {{ __('messages.egp') }}</strong></div>
  @endif
  <div class="summary-row"><span>{{ __('messages.shipping') }}</span><strong>{{ $totals['delivery'] > 0 ? number_format($totals['delivery'], 2).' '.__('messages.egp') : __('messages.free') }}</strong></div>
  @if($totals['delivery'] > 0 && $totals['free_over'] !== null)
    <p class="muted small-note">{{ __('messages.free_shipping_hint', ['amount' => number_format(max(0, $totals['free_over'] - $totals['subtotal']), 2)]) }}</p>
  @endif
  @if(config('vero.delivery.areas'))<p class="muted small-note">{{ __('messages.delivery_areas') }}: {{ config('vero.delivery.areas') }}</p>@endif
  <div class="summary-row total"><span>{{ __('messages.total') }}</span><strong>{{ number_format($totals['total'], 2) }} {{ __('messages.egp') }}</strong></div>
</div>
