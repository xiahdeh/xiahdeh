<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('core::layouts.partials.head')
<body>
<a class="skip-link" href="#content">{{ __('Skip to content') }}</a>

<main id="content" class="page page--auth" tabindex="-1">
    <div class="auth-card">
        <div class="auth-head">
            <a href="{{ config('xiahdeh.site_url') }}" aria-label="{{ config('xiahdeh.name') }}">
                <img src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-logo.png') }}" alt="{{ config('xiahdeh.name') }}" width="156" height="64">
            </a>
        </div>
        {{ $slot }}
        <x-ui::locale-switcher class="locale-switcher--guest" />
    </div>
</main>

@include('core::layouts.partials.scripts')
</body>
</html>
