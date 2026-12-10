@extends('shieldon::layout')

@section('title', __('shieldon::pages.rejection.title'))

@section('content')
    <h1>{{ __('shieldon::pages.rejection.heading') }}</h1>
    <p>{{ __('shieldon::pages.rejection.message') }}</p>
@endsection
