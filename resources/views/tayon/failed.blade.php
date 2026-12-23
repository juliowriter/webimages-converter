@extends('layouts.auth')

@section('content')
    @include('tayon.partials.failed', ['message' => $message, 'tayonUrl' => $tayonUrl])
@endsection
