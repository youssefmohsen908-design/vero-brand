@extends('layouts.admin')
@section('title', __('admin.nav_banners'))
@section('heading', __('admin.nav_banners'))
@section('top-actions')<a class="btn btn-sm" href="{{ route('admin.banners.create') }}"><i class="fa-solid fa-plus"></i> {{ __('admin.new_banner') }}</a>@endsection
@section('content')
<p class="muted">{{ __('admin.banners_intro') }}</p>
@if($banners->isEmpty())
  <section class="card empty"><p>{{ __('admin.no_banners') }}</p><a class="btn" href="{{ route('admin.banners.create') }}"><i class="fa-solid fa-plus"></i> {{ __('admin.add_first_banner') }}</a></section>
@else
<div class="banner-grid">
  @foreach($banners as $b)
    <article class="banner-card {{ $b->is_active ? '' : 'off' }}">
      <img src="{{ $b->image_url }}" alt="{{ $b->title }}" loading="lazy">
      <div class="body">
        <b>{{ $b->title }}</b>
        @if($b->subtitle)<span class="muted">{{ $b->subtitle }}</span>@endif
        <small class="muted">{{ __('admin.sort_n', ['n' => $b->sort_order]) }} @if($b->link_url) · {{ __('admin.opens') }} <span class="ltr">{{ \Illuminate\Support\Str::limit($b->link_url, 32) }}</span>@endif</small>
      </div>
      <div class="foot">
        <form class="toggle-form" method="POST" action="{{ route('admin.banners.toggle', $b) }}">@csrf @method('PATCH')
          <label class="check"><span class="switch"><input type="checkbox" @checked($b->is_active) data-autosubmit aria-label="{{ __('admin.activate_banner') }}"><span></span></span> {{ $b->is_active ? __('admin.active') : __('admin.hidden') }}</label>
        </form>
        <span style="margin-inline-start:auto" class="actions">
          <a class="btn btn-ghost btn-sm" href="{{ route('admin.banners.edit', $b) }}"><i class="fa-solid fa-pen"></i> {{ __('admin.edit') }}</a>
          <form method="POST" action="{{ route('admin.banners.destroy', $b) }}" data-confirm="{{ __('admin.confirm_delete_banner') }}">@csrf @method('DELETE')
            <button class="btn btn-danger btn-sm" type="submit" aria-label="{{ __('admin.delete') }}"><i class="fa-solid fa-trash"></i></button>
          </form>
        </span>
      </div>
    </article>
  @endforeach
</div>
@endif
@endsection
