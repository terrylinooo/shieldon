@extends('shieldon::layout')

@section('title', __('shieldon::pages.queue.title'))

@section('content')
    <h1>{{ __('shieldon::pages.queue.heading') }}</h1>
    <p>{{ __('shieldon::pages.queue.message') }}</p>

    @if ($position)
        <p role="status">{{ __('shieldon::pages.queue.position', ['position' => $position]) }}</p>
    @endif

    <a class="button" href="">{{ __('shieldon::pages.queue.retry') }}</a>
@endsection
