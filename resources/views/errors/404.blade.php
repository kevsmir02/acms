@extends('errors.layout')

@section('title', 'Page not found')
@section('code', '404')
@section('badge_label', 'Not Found')
@section('heading', 'Page not found')
@section('message', 'We couldn’t find that page. The link may have moved or the record may no longer be available. Nothing on your account was changed.')

@section('actions')
    <a href="{{ route('home', [], false) }}" class="btn btn-primary">Go to your workspace</a>
    <a href="{{ route('login', [], false) }}" class="btn btn-outline">Sign in</a>
@endsection
