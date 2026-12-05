@php
    $nav = app(\Modules\Core\Support\Nav::class);
    $user = auth()->user();
    $pageTitle = isset($title) ? $title.' · '.config('xiahdeh.name') : config('xiahdeh.name');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-sidenav="{{ request()->cookie('xiahdeh_sidenav') === 'collapsed' ? 'collapsed' : 'open' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f2f7ff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $pageTitle }}</title>
    <link rel="icon" type="image/png" href="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-mark.png') }}">
    <link rel="preload" href="{{ asset('modules/core/fonts/dm-sans.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ \Modules\Core\Support\Assets::url('core', 'app.css') }}">
    @foreach (app(\Modules\Core\Module\ModuleRegistry::class)->loaded() as $__slug)
        @if (is_file(public_path("modules/{$__slug}/app.css")))<link rel="stylesheet" href="{{ \Modules\Core\Support\Assets::url($__slug, 'app.css') }}">@endif
    @endforeach
    <x-ui::zone name="head" />
    @stack('styles')
    @livewireStyles
    {{-- Side menu state (open or collapsed to icons) is applied before the first paint: no jump. --}}
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">try { document.documentElement.dataset.sidenav = localStorage.getItem('xiahdeh:sidenav') === 'collapsed' ? 'collapsed' : 'open'; } catch (e) { document.documentElement.dataset.sidenav = 'open'; }</script>
</head>
<body @class(['has-sidenav' => auth()->check()])>
<a class="skip-link" href="#content">{{ __('Skip to content') }}</a>

@auth
    <aside class="sidenav" id="sidenav" x-data="sidenav" x-bind:class="mobileClass" x-on:sidenav:open.window="openMobile" x-on:keydown.escape.window="closeMobile" aria-label="{{ __('Main navigation') }}">
        <div class="sidenav__head">
            <a class="brand" href="{{ route('home') }}" wire:navigate.hover aria-label="{{ config('xiahdeh.name') }}">
                <img class="brand__full" src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-logo.png') }}" alt="{{ config('xiahdeh.name') }}" width="98" height="40">
                <img class="brand__mark" src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-mark.png') }}" alt="{{ config('xiahdeh.name') }}" width="36" height="36">
            </a>
            <button type="button" class="icon-btn icon-btn--sm sidenav__close" x-on:click="closeMobile" title="{{ __('Close the menu') }}" aria-label="{{ __('Close the menu') }}"><x-ui::icon name="x-mark" /></button>
            <button type="button" class="icon-btn icon-btn--sm sidenav__toggle" x-on:click="toggle" x-bind:aria-expanded="expanded" title="{{ __('Collapse the menu') }}" aria-label="{{ __('Collapse the menu') }}">
                <x-ui::icon name="chevron-double-left" />
            </button>
        </div>

        <nav class="sidenav__nav">
            <ul>
                @foreach ($nav->items('side') as $item)
                    @php $current = $nav->isActive($item); @endphp
                    <li>
                        <a href="{{ route($item['route']) }}" wire:navigate.hover title="{{ __($item['label']) }}" @class(['is-active' => $current]) @if ($current) aria-current="page" @endif>
                            <x-ui::icon :name="$item['icon']" />
                            <span class="sidenav__label">{{ __($item['label']) }}</span>
                            @if ($item['badge'])@livewire($item['badge'], [], key('nav-badge-'.$item['badge']))@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="sidenav__foot">
            <x-ui::zone name="sidenav.cards" />
            <x-ui::account-menu :user="$user" :items="$nav->items('user')" side />
            <p class="sidenav__legal"><span>{{ __('© :year :name', ['year' => now()->year, 'name' => config('xiahdeh.name')]) }}</span><span>v{{ \Modules\Core\Support\Version::current() }}</span></p>
        </div>
    </aside>
    <header class="topbar">
        <div class="topbar__inner">
            <a class="brand" href="{{ route('home') }}" wire:navigate.hover aria-label="{{ config('xiahdeh.name') }}">
                <img src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-logo.png') }}" alt="{{ config('xiahdeh.name') }}" width="98" height="40">
            </a>

            <nav class="mainnav" aria-label="{{ __('Main navigation') }}">
                @foreach ($nav->items('main') as $item)
                    <a href="{{ route($item['route']) }}" wire:navigate.hover title="{{ __($item['label']) }}" aria-label="{{ __($item['label']) }}" @class(['is-active' => $nav->isActive($item)]) @if ($nav->isActive($item)) aria-current="page" @endif>
                        <x-ui::icon :name="$item['icon']" /><span>{{ __($item['label']) }}</span>
                    </a>
                @endforeach
            </nav>

            <div class="topbar__actions">
                <x-ui::zone name="topbar.actions" />
                <div class="topbar__account"><x-ui::account-menu :user="$user" :items="$nav->items('user')" /></div>
            </div>
            {{-- Phones and tablets: the bell, then the burger at the far right (it opens the full-screen menu). --}}
            <button type="button" class="icon-btn topbar__burger" x-data x-on:click="$dispatch('sidenav:open')" aria-label="{{ __('Open the menu') }}" title="{{ __('Open the menu') }}" aria-controls="sidenav"><x-ui::icon name="bars-3" /></button>
        </div>
    </header>
@endauth

<main id="content" class="page @yield('page-class', $pageClass ?? '')" tabindex="-1">
    {{ $slot }}
    <div class="nav-skeleton" aria-hidden="true">
        <div class="nav-skeleton__title skeleton"></div>
        <div class="nav-skeleton__text skeleton"></div>
        <div class="nav-skeleton__grid">
            <div class="nav-skeleton__card skeleton"></div>
            <div class="nav-skeleton__card skeleton"></div>
            <div class="nav-skeleton__card skeleton"></div>
        </div>
    </div>
</main>

@auth
    <nav class="tabbar" aria-label="{{ __('Quick navigation') }}">
        @foreach ($nav->items('tabbar') as $item)
            <a href="{{ route($item['route']) }}" wire:navigate.hover @class(['is-active' => $nav->isActive($item)]) @if ($nav->isActive($item)) aria-current="page" @endif>
                <x-ui::icon :name="$item['icon']" /><span>{{ __($item['label']) }}</span>
                @if ($item['badge'])@livewire($item['badge'], [], key('tab-badge-'.$item['badge']))@endif
            </a>
        @endforeach
    </nav>
@endauth

<x-ui::toasts />
<x-ui::announcer />

@livewireScripts
<script src="{{ \Modules\Core\Support\Assets::url('core', 'app.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer data-navigate-once></script>
@foreach (app(\Modules\Core\Module\ModuleRegistry::class)->loaded() as $__slug)
    @if (is_file(public_path("modules/{$__slug}/app.js")))<script src="{{ \Modules\Core\Support\Assets::url($__slug, 'app.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer data-navigate-once></script>@endif
@endforeach
@stack('scripts')
</body>
</html>
