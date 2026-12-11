@php
  $hasOptions = ($product->variants_count ?? 0) > 0;
  $soldOut = $hasOptions ? ($product->purchasable_variants_count ?? 0) === 0 : $product->stock_quantity === 0;
@endphp
<article class="product-card">
  <a class="product-image" href="{{ route('shop.item', $product) }}" tabindex="-1" aria-hidden="true">
    @if($product->image_path)
      <img src="{{ $product->image_url }}" alt="" loading="lazy" decoding="async">
    @endif
    <span class="placeholder-mark">VERO</span>
    @if($product->is_featured)<span class="badge-featured">{{ __('messages.featured') }}</span>@endif
    @if($soldOut)<span class="sold-badge">{{ __('messages.sold_out') }}</span>@endif
  </a>
  <div class="product-info">
    <span class="eyebrow">{{ $product->category?->name }}</span>
    <h3><a href="{{ route('shop.item', $product) }}">{{ $product->name }}</a></h3>
    <p class="product-card-description">{{ $product->description ?: __('messages.description_none') }}</p>
    <strong class="price">{{ number_format($product->price, 2) }} <small>{{ __('messages.egp') }}</small></strong>
    @if($hasOptions)
      <a class="add-button" href="{{ route('shop.item', $product) }}">{{ $soldOut ? __('messages.sold_out') : __('messages.choose_option_btn') }}</a>
    @elseif(! $soldOut)
      <form method="POST" action="{{ route('cart.add') }}" class="card-add">
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <button class="add-button" type="submit">{{ __('messages.order_now') }}</button>
      </form>
    @else
      <span class="add-button is-disabled">{{ __('messages.sold_out') }}</span>
    @endif
  </div>
</article>
