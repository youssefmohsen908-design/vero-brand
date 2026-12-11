@extends('emails.layout')
@section('body')
<p><strong>{{ __('mail.new_device_title') }}</strong></p>
<p>{{ __('mail.new_device_body', ['device' => $device, 'ip' => $ip, 'time' => $time]) }}</p>
<p style="margin:24px 0;"><a href="{{ $lockUrl }}" style="display:inline-block;background:#000000;color:#ffffff;padding:14px 22px;text-decoration:none;font-weight:700;">{{ __('mail.lock_button') }}</a></p>
<p style="color:#555555;">{{ __('mail.lock_note') }}</p>
@endsection
