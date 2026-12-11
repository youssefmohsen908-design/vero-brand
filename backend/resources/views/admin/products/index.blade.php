@extends('layouts.admin')
@section('title', __('admin.nav_products'))
@section('heading', __('admin.nav_products'))
@section('top-actions')<a class="btn btn-sm" href="{{ route('admin.products.create') }}"><i class="fa-solid fa-plus"></i> {{ __('admin.new_product') }}</a>@endsection
@section('content')
<section class="card">
  <form class="filters" method="GET" action="{{ route('admin.products.index') }}" style="margin-bottom:16px">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('admin.product_search_ph') }}" maxlength="100" style="flex:1;min-width:200px">
    <select name="category" aria-label="{{ __('admin.category') }}">
      <option value="">{{ __('admin.all_categories') }}</option>
      @foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) request('category') === $c->id)>{{ $c->name }}</option>@endforeach
    </select>
    <select name="state" aria-label="{{ __('admin.status') }}">
      <option value="">{{ __('admin.all') }}</option>
      <option value="visible" @selected(request('state')==='visible')>{{ __('admin.visible_in_store') }}</option>
      <option value="hidden" @selected(request('state')==='hidden')>{{ __('admin.hidden') }}</option>
    </select>
    <button class="btn" type="submit"><i class="fa-solid fa-filter"></i> {{ __('admin.filter') }}</button>
  </form>

  <div class="table-wrap">
    <table class="t">
      <thead><tr><th>{{ __('admin.product') }}</th><th>{{ __('admin.category') }}</th><th>{{ __('admin.price') }}</th><th>{{ __('admin.stock') }}</th><th>{{ __('admin.visible') }}</th><th>{{ __('admin.featured') }}</th><th></th></tr></thead>
      <tbody>
      @forelse($products as $p)
        <tr>
          <td>
            <div style="display:flex;gap:12px;align-items:center">
              @if($p->image_url)<img class="thumb" src="{{ $p->image_url }}" alt="" loading="lazy">@else<span class="thumb ph"><i class="fa-solid fa-image"></i></span>@endif
              <div><b>{{ $p->name }}</b><br><small class="muted">{{ \Illuminate\Support\Str::limit((string) $p->description, 50) }}</small></div>
            </div>
          </td>
          <td>{{ $p->category?->name }}</td>
          <td><b>{{ number_format($p->price, 2) }}</b> {{ __('admin.egp') }}</td>
          <td>@if($p->stock_quantity === null)<span class="muted">{{ __('admin.unlimited') }}</span>@else<span class="badge {{ $p->stock_quantity <= 5 ? 'b-warn' : 'b-ok' }}">{{ $p->stock_quantity }}</span>@endif</td>
          <td>
            <form class="toggle-form" method="POST" action="{{ route('admin.products.flags', $p) }}">@csrf @method('PATCH')
              <input type="hidden" name="is_featured" value="{{ $p->is_featured ? 1 : 0 }}">
              <input type="hidden" name="is_available" value="{{ $p->is_available ? 0 : 1 }}">
              <label class="switch" title="{{ $p->is_available ? __('admin.hide_from_store') : __('admin.show_in_store') }}"><input type="checkbox" @checked($p->is_available) data-autosubmit aria-label="{{ __('admin.visible_in_store') }}"><span></span></label>
            </form>
          </td>
          <td>
            <form class="toggle-form" method="POST" action="{{ route('admin.products.flags', $p) }}">@csrf @method('PATCH')
              <input type="hidden" name="is_available" value="{{ $p->is_available ? 1 : 0 }}">
              <input type="hidden" name="is_featured" value="{{ $p->is_featured ? 0 : 1 }}">
              <label class="switch" title="{{ $p->is_featured ? __('admin.remove_featured') : __('admin.add_featured') }}"><input type="checkbox" @checked($p->is_featured) data-autosubmit aria-label="{{ __('admin.featured_product') }}"><span></span></label>
            </form>
          </td>
          <td>
            <div class="actions">
              <a class="btn btn-ghost btn-sm" href="{{ route('admin.products.edit', $p) }}"><i class="fa-solid fa-pen"></i> {{ __('admin.edit') }}</a>
              <form method="POST" action="{{ route('admin.products.destroy', $p) }}" data-confirm="{{ __('admin.confirm_delete_product', ['name' => $p->name]) }}">@csrf @method('DELETE')
                <button class="btn btn-danger btn-sm" type="submit" aria-label="{{ __('admin.delete') }}"><i class="fa-solid fa-trash"></i></button>
              </form>
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">{{ __('admin.no_products') }} <a href="{{ route('admin.products.create') }}"><u>{{ __('admin.add_first_product') }}</u></a></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  {{ $products->links('admin.partials.pager') }}
</section>
@endsection
