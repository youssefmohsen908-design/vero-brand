@extends('layouts.admin')
@section('title', __('admin.mail_title'))
@section('heading', __('admin.mail_title'))
@section('content')
<p class="muted">{{ __('admin.mail_intro') }}</p>
<div class="alert alert-ok" style="background:var(--warn-soft);color:var(--warn);border-color:transparent"><i class="fa-solid fa-circle-info"></i><span>{{ __('admin.mail_note') }}</span></div>

<form class="card form" style="max-width:560px" method="POST" action="{{ route('admin.mail.update') }}">
  @csrf @method('PUT')
  <h2 style="font-size:1.1rem">{{ __('admin.mail_verify_sender') }}</h2>
  <div class="field">
    <label for="from_address">{{ __('admin.mail_sender_address') }}</label>
    <input id="from_address" class="ltr" type="email" name="from_address" required maxlength="190" value="{{ old('from_address', $fromAddress) }}">
  </div>
  <div class="field">
    <label for="from_name">{{ __('admin.mail_sender_name') }}</label>
    <input id="from_name" name="from_name" required maxlength="100" value="{{ old('from_name', $fromName) }}">
  </div>
  <div class="form-actions"><button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> {{ __('admin.mail_save') }}</button></div>
</form>

<form class="card form" style="max-width:560px;margin-top:16px" method="POST" action="{{ route('admin.mail.test') }}">
  @csrf
  <p class="muted">{{ __('admin.mail_test_hint') }}</p>
  <div class="form-actions"><button class="btn" type="submit"><i class="fa-solid fa-paper-plane"></i> {{ __('admin.mail_test') }}</button></div>
</form>
<section class="card" style="margin-top:16px">
  <div class="card-head"><h2>{{ __('admin.mail_logs_title') }}</h2><span class="muted">{{ __('admin.mail_failed_24h', ['n' => $failedToday]) }}</span></div>
  <div style="overflow-x:auto">
  <table style="width:100%">
    <thead><tr><th>{{ __('admin.mail_log_when') }}</th><th>{{ __('admin.mail_log_to') }}</th><th>{{ __('admin.mail_log_type') }}</th><th>{{ __('admin.mail_log_status') }}</th></tr></thead>
    <tbody>
      @forelse($logs as $log)
        <tr>
          <td dir="ltr">{{ $log->created_at->format('Y-m-d H:i') }}</td>
          <td dir="ltr">{{ $log->recipient }}</td>
          <td dir="ltr">{{ $log->mailable }}</td>
          <td><span class="badge {{ $log->status === 'failed' ? 'badge-bad' : ($log->status === 'sent' ? 'badge-ok' : '') }}">{{ __('admin.mail_status_'.$log->status) }}</span>@if($log->error)<br><small class="muted ltr" dir="ltr">{{ $log->error }}</small>@endif</td>
        </tr>
      @empty
        <tr><td colspan="4" class="muted">{{ __('admin.mail_log_empty') }}</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
</section>
@endsection
