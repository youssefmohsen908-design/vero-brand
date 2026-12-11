@extends('emails.layout')
@section('body')
<p>{{ __('mail.code_intro_' . $purpose) }}</p>
<p style="font-size:34px;font-weight:800;letter-spacing:.4em;direction:ltr;text-align:center;margin:24px 0;">{{ $code }}</p>
<p style="color:#555555;">{{ __('mail.code_expiry', ['minutes' => $minutes]) }}</p>
@endsection
