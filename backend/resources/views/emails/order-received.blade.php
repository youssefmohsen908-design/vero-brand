@extends('emails.layout')
@section('body')
<p><strong>{{ __('mail.order_received_title') }}</strong></p>
<p>{{ __('mail.order_number_label') }}: <span dir="ltr">{{ $order->order_number }}</span></p>
<p>{{ __('mail.order_received_note') }}</p>
@endsection
