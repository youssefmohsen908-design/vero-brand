@extends('layouts.admin')
@php($editing = $banner->exists)
@section('title', $editing ? __('admin.edit_banner') : __('admin.new_banner'))
@section('heading', $editing ? __('admin.edit_banner_h') : __('admin.new_banner'))
@section('top-actions')<a class="btn btn-ghost btn-sm" href="{{ route('admin.banners.index') }}">{{ __('admin.back_banners') }}</a>@endsection
@section('content')
<p class="muted">{{ __('admin.banner_form_intro') }}</p>
<form class="card form" method="POST" enctype="multipart/form-data" action="{{ $editing ? route('admin.banners.update', $banner) : route('admin.banners.store') }}">
  @csrf
  @if($editing) @method('PUT') @endif

  @include('admin.partials.image-picker', ['current' => $banner->image_url, 'label' => $editing ? __('admin.banner_image_keep') : __('admin.banner_image')])

  <div class="row2">
    <div class="field"><label for="title">{{ __('admin.title') }}</label><input id="title" name="title" required maxlength="150" value="{{ old('title', $banner->title) }}"></div>
    <div class="field"><label for="subtitle">{{ __('admin.subtitle') }}</label><input id="subtitle" name="subtitle" maxlength="255" value="{{ old('subtitle', $banner->subtitle) }}"></div>
  </div>
  <div class="row2">
    <div class="field"><label for="link_url">{{ __('admin.link_on_click') }}</label><input id="link_url" class="ltr" name="link_url" maxlength="500" value="{{ old('link_url', $banner->link_url) }}" placeholder="/shop {{ __('admin.or') }} https://…"><small>{{ __('admin.link_empty_hint') }}</small></div>
    <div class="field"><label for="sort_order">{{ __('admin.sort_order') }}</label><input id="sort_order" class="ltr" type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $banner->sort_order ?? 0) }}"><small>{{ __('admin.smallest_first') }}</small></div>
  </div>
  <input type="hidden" name="is_active" value="0">
  <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $banner->is_active))> {{ __('admin.active_visible') }}</label>

  <div class="form-actions">
    <button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> {{ $editing ? __('admin.save') : __('admin.add_banner') }}</button>
    <a class="btn btn-ghost" href="{{ route('admin.banners.index') }}">{{ __('admin.cancel') }}</a>
  </div>
</form>
@endsection
