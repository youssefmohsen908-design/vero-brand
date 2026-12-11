@extends('layouts.app')
@section('title', ($selected ? $selected->name : __('messages.shop')).' · Vero')
@section('description', __('messages.shop_description'))
@section('content')
@php($formAction = $selected ? route('shop', $selected->slug) : route('shop'))
<section class="page-heading">
  <span class="eyebrow">Vero · {{ __('messages.shop') }}</span>
  <h1>{{ $selected ? $selected->name : __('messages.shop') }}</h1>
</section>

<nav class="category-pills" aria-label="{{ __('messages.categories') }}">
  <a href="{{ route('shop') }}" class="{{ $selected ? '' : 'active' }}">{{ __('messages.all') }}</a>
  @foreach($categories as $category)
    <a href="{{ route('shop', $category->slug) }}" class="{{ $selected && $selected->id === $category->id ? 'active' : '' }}">{{ $category->name }}</a>
  @endforeach
</nav>

<section class="section-wrap">
  <form class="filter-bar" method="GET" action="{{ $formAction }}" role="search">
    <label class="filter-search">
      <span class="visually-hidden">{{ __('messages.search') }}</span>
      <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
      <input type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="{{ __('messages.search_placeholder') }}">
    </label>
    <label class="filter-field">
      <span class="visually-hidden">{{ __('messages.sort') }}</span>
      <select name="sort">
        <option value="newest" @selected(request('sort','newest')==='newest')>{{ __('messages.sort_newest') }}</option>
        <option value="price_asc" @selected(request('sort')==='price_asc')>{{ __('messages.sort_price_asc') }}</option>
        <option value="price_desc" @selected(request('sort')==='price_desc')>{{ __('messages.sort_price_desc') }}</option>
        <option value="name" @selected(request('sort')==='name')>{{ __('messages.sort_name') }}</option>
      </select>
    </label>
    @if($sizeOptions->isNotEmpty())
      <label class="filter-field">
        <span class="visually-hidden">{{ __('messages.pd_size') }}</span>
        <select name="size">
          <option value="">{{ __('messages.filter_all_sizes') }}</option>
          @foreach($sizeOptions as $size)<option value="{{ $size }}" @selected(request('size')===$size)>{{ $size }}</option>@endforeach
        </select>
      </label>
    @endif
    @if($colorOptions->isNotEmpty())
      <label class="filter-field">
        <span class="visually-hidden">{{ __('messages.pd_colour') }}</span>
        <select name="color">
          <option value="">{{ __('messages.filter_all_colors') }}</option>
          @foreach($colorOptions as $color)<option value="{{ $color }}" @selected(request('color')===$color)>{{ $color }}</option>@endforeach
        </select>
      </label>
    @endif
    <label class="filter-field filter-price">
      <span class="visually-hidden">{{ __('messages.price_min') }}</span>
      <input type="number" name="min" min="0" step="0.01" value="{{ request('min') }}" placeholder="{{ __('messages.price_min') }}">
    </label>
    <label class="filter-field filter-price">
      <span class="visually-hidden">{{ __('messages.price_max') }}</span>
      <input type="number" name="max" min="0" step="0.01" value="{{ request('max') }}" placeholder="{{ __('messages.price_max') }}">
    </label>
    <label class="check filter-check"><input type="checkbox" name="in_stock" value="1" @checked(request()->boolean('in_stock'))> {{ __('messages.filter_in_stock') }}</label>
    <div class="filter-actions">
      <button class="button button-dark" type="submit">{{ __('messages.apply') }}</button>
      <a class="reset-link" href="{{ $formAction }}">{{ __('messages.reset_filters') }}</a>
    </div>
  </form>

  <p class="muted results-count">{{ trans_choice('messages.results_count', $products->total(), ['count' => $products->total()]) }}</p>

  <div class="product-grid">
    @forelse($products as $product)
      @include('partials.product-card', ['product' => $product])
    @empty
      <div class="empty-state">
        <p>{{ __('messages.no_results') }}</p>
        <a class="button button-dark" href="{{ $formAction }}">{{ __('messages.reset_filters') }}</a>
      </div>
    @endforelse
  </div>
  <div class="pagination-wrap">{{ $products->links('pagination::bootstrap-5') }}</div>
</section>
@endsection
