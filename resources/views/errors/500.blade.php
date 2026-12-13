@extends('errors.layout')

@section('title', 'Server error')
@section('code', '500')
@section('badge_class', 'badge-danger')
@section('badge_label', 'Server Error')
@section('heading', 'Something went wrong')
@section('message', 'Something went wrong on our side. Nothing was changed. Try again in a moment, or return to your workspace.')

@section('actions')
    <a href="{{ url()->previous(route('home', [], false)) }}" class="btn btn-primary">Try again</a>
    <a href="{{ route('home', [], false) }}" class="btn btn-outline">Go to your workspace</a>
@endsection
