@extends('shieldon::layout')

@section('title', __('shieldon::pages.challenge.title'))

{{-- Styles of the CAPTCHA driver (HasStyles), in the layout's nonce'd <style>. --}}
@if ($captchaStyles)
    @push('styles')
        {{ $captchaStyles }}
    @endpush
@endif

@section('content')
    <h1>{{ __('shieldon::pages.challenge.heading') }}</h1>
    <p>{{ __('shieldon::pages.challenge.message') }}</p>

    @if ($failed)
        <p class="error" role="alert">{{ __('shieldon::pages.challenge.failed') }}</p>
    @endif

    <form method="post" action="{{ $formAction }}">
        <input type="hidden" name="return" value="{{ $returnTo }}">
        {{ $captcha }}
        <button type="submit" class="button">{{ __('shieldon::pages.challenge.submit') }}</button>
    </form>

    <p class="muted"><a href="{{ $returnTo }}">{{ __('shieldon::pages.challenge.reload') }}</a></p>
@endsection
