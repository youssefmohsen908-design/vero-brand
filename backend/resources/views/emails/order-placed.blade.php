@extends('emails.layout')
@section('body')
<p><strong>{{ __('mail.order_placed_title') }}</strong></p>
<p>{{ __('mail.order_number_label') }}: <span dir="ltr">{{ $order->order_number }}</span></p>
<p>{{ __('mail.total_label') }}: {{ number_format($order->total, 2) }} {{ __('messages.egp') }}</p>
<p>{{ __('messages.pm_' . $order->payment_method) }}</p>
@if($order->items->isNotEmpty())
<p><strong>{{ __('mail.items_label') }}</strong></p>
@foreach($order->items as $item)
<p>{{ $item->product_name }} &times; {{ $item->quantity }} @if($item->selected_size) | {{ __('messages.option_size') }}: {{ $item->selected_size }} @endif @if($item->selected_color) | {{ $item->selected_color }} @endif</p>
@endforeach
@endif
<p>{{ __('mail.order_placed_note') }}</p>
@endsection
