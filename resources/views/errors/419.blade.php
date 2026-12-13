@extends('errors.layout')

@section('title', 'Session expired')
@section('code', '419')
@section('badge_class', 'badge-warning')
@section('badge_label', 'Session Expired')
@section('heading', 'Session expired')
@section('message', 'Your session ended for security. Sign in again to continue. Any unsaved changes were not submitted.')

@section('actions')
    <a href="{{ route('login', [], false) }}" class="btn btn-primary">Sign in</a>
    <a href="{{ url()->current() }}" class="btn btn-outline">Reload page</a>
@endsection
