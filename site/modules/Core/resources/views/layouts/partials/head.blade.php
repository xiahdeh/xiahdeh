{{-- <head> of the pages without the application menu (sign-in, embedded visitor pages). --}}
@php
    $pageTitle = isset($title) ? $title.' · '.config('xiahdeh.name') : config('xiahdeh.name');
@endphp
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
</head>
