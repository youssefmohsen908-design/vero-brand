@extends('layouts.app')
@section('title', $product->name.' · Vero')
@section('description', \Illuminate\Support\Str::limit($product->description ?: __('messages.meta_description'), 155))
@section('content')
@php
  $isAr = app()->getLocale() === 'ar';
  $gallery = $product->gallery_urls;
  $hasOptions = $product->variants->isNotEmpty();
  $sizes = $product->variants->pluck('size')->filter()->unique()->values();
  $colors = $product->variants->pluck('color')->filter()->unique()->values();
  $variantData = $product->variants->map(fn ($v) => [
      'id' => $v->id, 'size' => $v->size, 'color' => $v->color,
      'stock' => $v->stock_quantity, 'available' => $v->isPurchasable(),
  ])->values();
  $soldOut = $hasOptions ? ($product->purchasable_variants_count ?? 0) === 0 : $product->stock_quantity === 0;
@endphp
<section class="pd" aria-labelledby="pd-title">
  <a class="pd-back" href="{{ route('shop', $product->category?->slug) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> {{ __('messages.back_to_shop') }}</a>

  <div class="pd-grid">
    <div class="pd-gallery">
      @if(count($gallery) > 1)
        <div class="pd-thumbs" role="group" aria-label="{{ __('messages.pd_gallery') }}">
          @foreach($gallery as $image)
            <button type="button" class="pd-thumb" data-gallery-src="{{ $image }}" aria-label="{{ __('messages.pd_gallery') }} {{ $loop->iteration }}" @if($loop->first) aria-current="true" @endif>
              <img src="{{ $image }}" alt="" loading="lazy">
            </button>
          @endforeach
        </div>
      @endif

      <button type="button" class="pd-main" id="pd-zoom-trigger" aria-label="{{ __('messages.pd_zoom') }}">
        @if($gallery)
          <img id="product-main-image" src="{{ $gallery[0] }}" alt="{{ $product->name }}" decoding="async">
        @else
          <span class="placeholder-mark">VERO</span>
        @endif
        <span class="pd-zoom-hint" aria-hidden="true"><i class="fa-solid fa-magnifying-glass-plus"></i></span>
      </button>
    </div>

    <div class="pd-info">
      <div class="pd-heading">
        <span class="eyebrow">{{ $product->category?->name }}</span>
        @if($product->is_featured)<span class="badge-featured inline">{{ __('messages.featured') }}</span>@endif
      </div>
      <h1 id="pd-title">{{ $product->name }}</h1>
      <p class="pd-price">{{ number_format($product->price, 2) }} <small>{{ __('messages.egp') }}</small></p>

      <form method="POST" action="{{ route('cart.add') }}" class="pd-form" id="pd-form">
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <input type="hidden" name="variant_id" id="pd-variant-id" value="">

        @if($hasOptions)
          @if($colors->isNotEmpty())
            <fieldset class="pd-opt">
              <legend>{{ __('messages.pd_colour') }}: <span class="pd-opt-value" id="pd-color-label"></span></legend>
              <div class="pd-chips">
                @foreach($colors as $color)
                  <label class="pd-chip pd-chip-color"><input type="radio" name="pd_color" value="{{ $color }}"><span class="color-dot color-{{ \Illuminate\Support\Str::slug($color) }}" aria-hidden="true"></span><span>{{ $color }}</span></label>
                @endforeach
              </div>
            </fieldset>
          @endif
          @if($sizes->isNotEmpty())
            <fieldset class="pd-opt">
              <legend>{{ __('messages.pd_size') }}: <span class="pd-opt-value" id="pd-size-label"></span></legend>
              <div class="pd-chips">
                @foreach($sizes as $size)
                  <label class="pd-chip"><input type="radio" name="pd_size" value="{{ $size }}"><span>{{ $size }}</span></label>
                @endforeach
              </div>
            </fieldset>
          @endif
          <p class="pd-stock" id="pd-stock" role="status" aria-live="polite"></p>
          <p class="pd-alert" id="pd-alert" role="alert" hidden></p>
          <script type="application/json" id="pd-variant-data">@json($variantData)</script>
        @elseif(count($product->available_colors ?? []))
          <fieldset class="product-colors"><legend>{{ __('messages.pd_colour') }}</legend>
            @foreach($product->available_colors as $color)
              <label class="color-choice"><input type="radio" name="color" value="{{ $color }}" @checked($loop->first)><span class="color-dot color-{{ \Illuminate\Support\Str::slug($color) }}"></span><span>{{ $color }}</span></label>
            @endforeach
          </fieldset>
        @endif

        <div class="pd-buy">
          <label class="pd-qty"><span>{{ __('messages.qty') }}</span>
            <input type="number" name="quantity" min="1" max="50" value="1" inputmode="numeric" @disabled($soldOut)>
          </label>
          <button class="button button-dark pd-cta" type="submit" @disabled($soldOut || $hasOptions)>
            {{ $soldOut ? __('messages.sold_out') : __('messages.add_to_cart') }}
          </button>
        </div>
      </form>

      <div class="pd-acc-list">
        <details class="pd-acc" open>
          <summary>{{ __('messages.pd_product_details') }}</summary>
          <div class="pd-acc-body"><p class="description">{{ $product->description ?: __('messages.description_none') }}</p></div>
        </details>
        <details class="pd-acc">
          <summary>{{ __('messages.pd_delivery_returns') }}</summary>
          <div class="pd-acc-body">
            <p><strong>{{ __('messages.pd_deliver_to') }}:</strong> {{ __('messages.pd_home') }}</p>
            <p><strong>{{ __('messages.pd_return_label') }}:</strong> {{ __('messages.pd_return_value') }}</p>
            <p>{{ __('messages.pd_cod') }}</p>
          </div>
        </details>
      </div>
      <p class="muted pd-note">{{ __('messages.ingredients_note') }}</p>
    </div>
  </div>

  <dialog class="pd-zoom" id="pd-zoom" aria-label="{{ $product->name }}">
    <div class="pd-zoom-bar">
      <button type="button" class="pd-zoom-close" data-zoom-close><i class="fa-solid fa-xmark" aria-hidden="true"></i> {{ __('messages.pd_close') }}</button>
    </div>
    <div class="pd-zoom-scroll"><img id="pd-zoom-img" src="{{ $gallery[0] ?? '' }}" alt="{{ $product->name }}"></div>
  </dialog>

  @if($related->isNotEmpty())
    <div class="section-heading"><div><span class="eyebrow">{{ $product->category?->name }}</span><h2>{{ __('messages.related_items') }}</h2></div></div>
    <div class="product-grid">
      @foreach($related as $item)@include('partials.product-card', ['product' => $item])@endforeach
    </div>
  @endif
</section>
@endsection
