@extends('emails.layout')
@section('body')
@foreach($lines as $line)
<p>{{ $line }}</p>
@endforeach
@endsection
