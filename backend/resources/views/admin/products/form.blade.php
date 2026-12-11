@extends('layouts.admin')
@php($editing = $product->exists)
@section('title', $editing ? __('admin.edit_product') : __('admin.new_product'))
@section('heading', $editing ? __('admin.edit_named', ['name' => $product->name]) : __('admin.new_product'))
@section('top-actions')<a class="btn btn-ghost btn-sm" href="{{ route('admin.products.index') }}">{{ __('admin.back_products') }}</a>@endsection
@section('content')
@if($categories->isEmpty())
  <div class="alert alert-bad"><i class="fa-solid fa-triangle-exclamation"></i><span>{{ __('admin.no_categories') }} <a href="{{ route('admin.categories.index') }}"><u>{{ __('admin.add_category_first') }}</u></a> {{ __('admin.then_add_product') }}</span></div>
@endif
<form class="card form" method="POST" enctype="multipart/form-data" action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}">
  @csrf
  @if($editing) @method('PUT') @endif

  <div class="row2">
    <div class="field"><label for="name">{{ __('admin.product_name') }}</label><input id="name" name="name" required maxlength="150" value="{{ old('name', $product->name) }}"></div>
    <div class="field">
      <label for="category_id">{{ __('admin.category') }}</label>
      <select id="category_id" name="category_id" required>
        <option value="">{{ __('admin.choose_category') }}</option>
        @foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id', $product->category_id) === $c->id)>{{ $c->name }}</option>@endforeach
      </select>
    </div>
  </div>

  <div class="field"><label for="description">{{ __('admin.description') }}</label><textarea id="description" name="description" maxlength="2000" placeholder="{{ __('admin.product_desc_ph') }}">{{ old('description', $product->description) }}</textarea></div>

  <div class="row2">
    <div class="field"><label for="price">{{ __('admin.price_egp') }}</label><input id="price" class="ltr" type="number" name="price" min="0" max="100000" step="0.01" required value="{{ old('price', $product->price !== null ? number_format((float) $product->price, 2, '.', '') : '') }}"></div>
    <div class="field"><label for="stock_quantity">{{ __('admin.stock_qty') }}</label><input id="stock_quantity" class="ltr" type="number" name="stock_quantity" min="0" step="1" value="{{ old('stock_quantity', $product->stock_quantity) }}" placeholder="{{ __('admin.stock_ph') }}"><small>{{ __('admin.stock_hint') }}</small></div>
  </div>

  @include('admin.partials.image-picker', ['current' => $product->image_url, 'label' => __('admin.product_image'), 'removable' => true])

  <div class="field">
    <label for="gallery_images">{{ app()->getLocale() === 'ar' ? 'صور إضافية للمنتج (حتى 10 صور)' : 'Additional product photos (up to 10)' }}</label>
    <input id="gallery_images" type="file" name="gallery_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
    <small>{{ app()->getLocale() === 'ar' ? 'يمكنك اختيار عدة صور مرة واحدة. الحد ٤ ميجابايت لكل صورة. علّم الصور اللي عايز تحذفها عند الحفظ.' : 'Select multiple photos at once. Each photo can be up to 4 MB. Mark an existing photo to remove it on save.' }}</small>
    @if($product->gallery_images)
      <div class="product-gallery-admin">
        @foreach($product->gallery_images as $path)
          <label class="gallery-photo">
            <img src="{{ \App\Support\Media::url($path) }}" alt="" loading="lazy">
            <span><input type="checkbox" name="remove_gallery[]" value="{{ hash('sha256', $path) }}" @checked(in_array(hash('sha256', $path), (array) old('remove_gallery', []), true))>
            {{ __('admin.gallery_remove') }} {{ $loop->iteration }}</span>
          </label>
        @endforeach
      </div>
    @endif
  </div>
  <div class="field">
    <label for="available_colors">{{ app()->getLocale() === 'ar' ? 'الألوان المتاحة' : 'Available colours' }}</label>
    <input id="available_colors" name="available_colors" maxlength="500" value="{{ old('available_colors', implode(',', $product->available_colors ?? ['white','black','brown'])) }}" placeholder="white,black,brown">
    <small>{{ app()->getLocale() === 'ar' ? 'اكتب أسماء الألوان مفصولة بفاصلة، واحذف أي لون لإزالته. الافتراضي: أبيض، أسود، بني.' : 'Enter comma-separated colour names; remove a name to delete that colour. Defaults: white, black, brown.' }}</small>
  </div>

  <section class="field" id="variants-section">
    <input type="hidden" name="replace_variants" value="1">
    <label>{{ __('admin.variants_title') }}</label>
    <small>{{ __('admin.variants_hint') }}</small>
    <div class="variant-table" id="variant-rows">
      <div class="variant-row variant-head" aria-hidden="true"><span>{{ __('admin.variant_size') }}</span><span>{{ __('admin.variant_color') }}</span><span>{{ __('admin.variant_stock') }}</span><span>{{ __('admin.variant_available') }}</span><span></span></div>
      @php($existingRows = $product->variants->map(fn ($v) => ['id' => $v->id, 'size' => $v->size, 'color' => $v->color, 'stock' => $v->stock_quantity, 'available' => $v->is_available])->values()->all())
      @foreach(array_merge($existingRows, array_fill(0, 3, ['id' => null, 'size' => null, 'color' => null, 'stock' => null, 'available' => true])) as $i => $row)
        <div class="variant-row">
          <input type="hidden" name="variants[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
          <input name="variants[{{ $i }}][size]" maxlength="20" placeholder="M" value="{{ old("variants.$i.size", $row['size'] ?? '') }}" aria-label="{{ __('admin.variant_size') }}">
          <input name="variants[{{ $i }}][color]" maxlength="40" placeholder="Black" value="{{ old("variants.$i.color", $row['color'] ?? '') }}" aria-label="{{ __('admin.variant_color') }}">
          <input class="ltr" type="number" min="0" step="1" name="variants[{{ $i }}][stock]" placeholder="∞" value="{{ old("variants.$i.stock", $row['stock'] ?? '') }}" aria-label="{{ __('admin.variant_stock') }}">
          <label class="check"><input type="checkbox" name="variants[{{ $i }}][available]" value="1" @checked(old("variants.$i.available", $row['available'] ?? true))> {{ __('admin.variant_available') }}</label>
          <button type="button" class="btn btn-ghost btn-sm" data-remove-row aria-label="{{ __('admin.variant_remove') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
      @endforeach
    </div>
    <button type="button" class="btn btn-ghost btn-sm" id="add-variant-row"><i class="fa-solid fa-plus" aria-hidden="true"></i> {{ __('admin.variant_add_row') }}</button>
  </section>

  <div style="display:flex;gap:28px;flex-wrap:wrap">
    <input type="hidden" name="is_available" value="0"><label class="check"><input type="checkbox" name="is_available" value="1" @checked(old('is_available', $product->is_available))> {{ __('admin.visible_in_store') }}</label>
    <input type="hidden" name="is_featured" value="0"><label class="check"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured))> {{ __('admin.featured_home') }}</label>
  </div>

  <div class="form-actions">
    <button class="btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> {{ $editing ? __('admin.save_changes') : __('admin.add_product') }}</button>
    <a class="btn btn-ghost" href="{{ route('admin.products.index') }}">{{ __('admin.cancel') }}</a>
  </div>
</form>
@endsection
