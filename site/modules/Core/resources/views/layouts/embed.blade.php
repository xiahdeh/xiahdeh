<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
{{-- Pages meant to sit in an iframe on www.xiahdeh.com (and to work on their own): no menu, no logo header. --}}
@include('core::layouts.partials.head')
<body class="embed">
<a class="skip-link" href="#content">{{ __('Skip to content') }}</a>

<main id="content" class="page page--embed" tabindex="-1">
    {{ $slot }}
    <p class="embed__credit muted small">
        {{ __('Analysis by') }}
        <a href="{{ config('xiahdeh.site_url') }}" target="_blank" rel="noopener">{{ config('xiahdeh.name') }}</a>
    </p>
</main>

@include('core::layouts.partials.scripts')
</body>
</html>
