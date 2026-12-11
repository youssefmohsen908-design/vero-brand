{{-- Image field: upload from the device or paste a link. Expects $current (url|null), optional $label, $removable --}}
<div class="field">
  <span class="lbl">{{ $label ?? __('admin.image') }}</span>
  <div class="imgpick" data-imgpick data-current="{{ $current }}">
    <div class="tabs" role="tablist">
      <button type="button" class="tab on" data-tab="upload" role="tab"><i class="fa-solid fa-upload"></i> {{ __('admin.upload_device') }}</button>
      <button type="button" class="tab" data-tab="link" role="tab"><i class="fa-solid fa-link"></i> {{ __('admin.image_link') }}</button>
    </div>
    <div class="pane" data-pane="upload">
      <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
      <small>{{ __('admin.upload_hint') }}</small>
    </div>
    <div class="pane" data-pane="link" hidden>
      <input class="ltr" type="url" name="image_url" placeholder="https://example.com/photo.jpg" value="{{ old('image_url') }}">
      <small>{{ __('admin.link_hint') }}</small>
    </div>
    <img class="preview" src="{{ $current }}" alt="{{ __('admin.preview_alt') }}" @if(!$current) hidden @endif>
    @if(($removable ?? false) && $current)
      <label class="check"><input type="checkbox" name="remove_image" value="1"> {{ __('admin.remove_image') }}</label>
    @endif
  </div>
</div>
