@extends('layouts.admin')
@section('title', __('admin.nav_categories'))
@section('heading', __('admin.nav_categories'))
@section('content')
<section class="card">
  <div class="card-head"><h2>{{ __('admin.add_category') }}</h2></div>
  <form class="form" method="POST" action="{{ route('admin.categories.store') }}">
    @csrf
    <div class="row2">
      <div class="field"><label for="n-name">{{ __('admin.category_name') }}</label><input id="n-name" name="name" required maxlength="100" value="{{ old('name') }}" placeholder="{{ __('admin.category_ph') }}"></div>
      <div class="field"><label for="n-sort">{{ __('admin.sort_order') }}</label><input id="n-sort" class="ltr" type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', 0) }}"><small>{{ __('admin.smallest_first') }}</small></div>
    </div>
    <div class="field"><label for="n-desc">{{ __('admin.description_optional') }}</label><input id="n-desc" name="description" maxlength="500" value="{{ old('description') }}"></div>
    <input type="hidden" name="is_active" value="0">
    <label class="check"><input type="checkbox" name="is_active" value="1" checked> {{ __('admin.visible_on_site') }}</label>
    <div class="form-actions"><button class="btn" type="submit"><i class="fa-solid fa-plus"></i> {{ __('admin.add_category_btn') }}</button></div>
  </form>
</section>

<section class="card">
  <div class="card-head"><h2>{{ __('admin.current_categories', ['n' => $categories->count()]) }}</h2></div>
  <div class="table-wrap">
    <table class="t" style="min-width:760px">
      <thead><tr><th>{{ __('admin.name') }}</th><th>{{ __('admin.description') }}</th><th>{{ __('admin.sort_order') }}</th><th>{{ __('admin.visible') }}</th><th>{{ __('admin.nav_products') }}</th><th></th></tr></thead>
      <tbody>
      @forelse($categories as $c)
        <tr>
          <td colspan="4" style="padding:0">
            <form id="cat-{{ $c->id }}" method="POST" action="{{ route('admin.categories.update', $c) }}" style="display:grid;grid-template-columns:1.2fr 1.6fr 90px 70px;gap:10px;align-items:center;padding:13px 12px">
              @csrf @method('PUT')
              <input class="mini-input" name="name" required maxlength="100" value="{{ $c->name }}" aria-label="{{ __('admin.name') }}">
              <input class="mini-input" name="description" maxlength="500" value="{{ $c->description }}" aria-label="{{ __('admin.description') }}">
              <input class="mini-input ltr" type="number" name="sort_order" min="0" max="9999" value="{{ $c->sort_order }}" aria-label="{{ __('admin.sort_order') }}">
              <input type="hidden" name="is_active" value="0">
              <label class="switch"><input type="checkbox" name="is_active" value="1" @checked($c->is_active) aria-label="{{ __('admin.visible') }}"><span></span></label>
            </form>
          </td>
          <td><span class="badge">{{ $c->products_count }}</span></td>
          <td>
            <div class="actions">
              <button class="btn btn-ghost btn-sm" type="submit" form="cat-{{ $c->id }}"><i class="fa-solid fa-floppy-disk"></i> {{ __('admin.save') }}</button>
              <form method="POST" action="{{ route('admin.categories.destroy', $c) }}" data-confirm="{{ __('admin.confirm_delete_category', ['name' => $c->name]) }}">@csrf @method('DELETE')
                <button class="btn btn-danger btn-sm" type="submit" aria-label="{{ __('admin.delete') }}" @disabled($c->products_count > 0) title="{{ $c->products_count > 0 ? __('admin.category_has_products') : __('admin.delete') }}"><i class="fa-solid fa-trash"></i></button>
              </form>
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="empty">{{ __('admin.no_categories') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <p class="muted small" style="margin-top:12px">{{ __('admin.category_delete_note') }}</p>
</section>
@endsection
