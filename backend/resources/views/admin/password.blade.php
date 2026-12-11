@extends('layouts.admin')
@section('title', __('admin.nav_password'))
@section('heading', __('admin.nav_password'))
@section('content')
<form class="card form" style="max-width:520px" method="POST" action="{{ route('admin.password.update') }}">
  @csrf @method('PUT')
  @foreach([['current_password',__('admin.pw_current'),'current-password'],['password',__('admin.pw_new'),'new-password'],['password_confirmation',__('admin.pw_confirm'),'new-password']] as [$name,$label,$ac])
    <div class="field">
      <label for="{{ $name }}">{{ $label }}</label>
      <div class="pw"><input id="{{ $name }}" class="ltr" type="password" name="{{ $name }}" required autocomplete="{{ $ac }}"><button type="button" data-toggle-pw="{{ $name }}" aria-label="{{ __('admin.toggle_pw') }}"><i class="fa-solid fa-eye"></i></button></div>
      @if($name === 'password')<small>{{ __('admin.pw_hint') }}</small>@endif
    </div>
  @endforeach
  <div class="form-actions"><button class="btn" type="submit"><i class="fa-solid fa-key"></i> {{ __('admin.nav_password') }}</button></div>
</form>
@endsection
