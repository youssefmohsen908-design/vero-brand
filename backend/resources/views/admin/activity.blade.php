@extends('layouts.admin')
@section('title', __('admin.nav_activity'))
@section('heading', __('admin.nav_activity'))
@section('content')
<section class="card">
  <div class="table-wrap">
    <table class="t">
      <thead><tr><th>{{ __('admin.log_time') }}</th><th>{{ __('admin.log_user') }}</th><th>{{ __('admin.log_action') }}</th><th>{{ __('admin.log_details') }}</th><th>IP</th></tr></thead>
      <tbody>
      @forelse($logs as $log)
        <tr>
          <td class="ltr">{{ $log->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</td>
          <td>{{ $log->user?->name ?? '—' }}</td>
          <td><span class="badge ltr">{{ $log->action }}</span></td>
          <td><small class="ltr">{{ $log->subject_type }}@if($log->subject_id) #{{ $log->subject_id }}@endif @if($log->properties) {{ json_encode($log->properties, JSON_UNESCAPED_UNICODE) }}@endif</small></td>
          <td class="ltr">{{ $log->ip_address }}</td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">{{ __('admin.no_activity') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  {{ $logs->links('admin.partials.pager') }}
</section>
@endsection
