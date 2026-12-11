@extends('layouts.admin')
@section('title', __('admin.complaint'))
@section('heading', __('admin.complaint_title', ['subject' => \Illuminate\Support\Str::limit($complaint->subject, 40)]))
@section('top-actions')<a class="btn btn-ghost btn-sm" href="{{ route('admin.complaints.index') }}">{{ __('admin.back_complaints') }}</a>@endsection
@section('content')
<div class="grid-2">
  <section class="card" style="display:grid;gap:16px;align-content:start">
    <div class="card-head" style="margin:0"><h2>{{ $complaint->subject }}</h2><span class="badge b-{{ $complaint->status }}">{{ __('messages.complaint_status.'.$complaint->status) }}</span></div>
    <dl class="kv">
      <dt>{{ __('admin.customer') }}</dt><dd>{{ $complaint->user?->name ?? __('admin.deleted_customer') }}</dd>
      @if($complaint->user)
        <dt>{{ __('admin.phone_short') }}</dt><dd class="ltr"><a href="tel:{{ $complaint->user->phone }}">{{ $complaint->user->phone }}</a></dd>
        @if($complaint->user->phone)<dt>{{ __('admin.phone_short') }}</dt><dd class="ltr"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $complaint->user->phone) }}">{{ $complaint->user->phone }}</a></dd>@endif
      @endif
      <dt>{{ __('admin.date') }}</dt><dd>{{ $complaint->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</dd>
    </dl>
    <div><div class="lbl" style="font-weight:700;margin-bottom:6px">{{ __('admin.message') }}</div><div class="msg">{{ $complaint->message }}</div></div>
    @if($complaint->admin_reply)
      <div><div class="lbl" style="font-weight:700;margin-bottom:6px">{{ __('admin.last_reply', ['name' => $complaint->repliedBy?->name ?? __('admin.admin_team'), 'date' => $complaint->replied_at?->timezone(config('app.timezone'))->format('d/m H:i')]) }}</div><div class="msg reply">{{ $complaint->admin_reply }}</div></div>
    @endif
  </section>

  <section class="card">
    <div class="card-head"><h2>{{ __('admin.reply_followup') }}</h2></div>
    <form class="form" method="POST" action="{{ route('admin.complaints.update', $complaint) }}">
      @csrf @method('PUT')
      <div class="field">
        <label for="status">{{ __('admin.status') }}</label>
        <select id="status" name="status">
          @foreach(\App\Models\Complaint::STATUSES as $s)<option value="{{ $s }}" @selected(old('status', $complaint->status) === $s)>{{ __('messages.complaint_status.'.$s) }}</option>@endforeach
        </select>
      </div>
      <div class="field">
        <label for="admin_reply">{{ __('admin.reply_to_customer') }}</label>
        <textarea id="admin_reply" name="admin_reply" maxlength="3000" placeholder="{{ __('admin.reply_ph') }}">{{ old('admin_reply', $complaint->admin_reply) }}</textarea>
        <small>{{ __('admin.reply_hint') }}</small>
      </div>
      <button class="btn" type="submit"><i class="fa-solid fa-paper-plane"></i> {{ __('admin.save_send_reply') }}</button>
    </form>
  </section>
</div>
@endsection
