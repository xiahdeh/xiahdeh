{{-- Standalone error page (no Livewire, no session assumptions). Variables: $code, $title, $text --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ config('xiahdeh.name') }}</title>
    <link rel="stylesheet" href="{{ \Modules\Core\Support\Assets::url('core', 'app.css') }}">
</head>
<body>
<main class="page page--auth">
    <div class="card empty" style="padding:var(--spacer-4) var(--spacer-2)">
        <img class="empty__mascot" src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-mark.png') }}" alt="" width="140" height="140">
        <p class="script">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $text }}</p>
        <div class="row" style="justify-content:center">
            <a class="btn" href="{{ url('/') }}">{{ __('Back to the app') }}</a>
            @if ($code === 419)
                <a class="btn btn--outline" href="javascript:location.reload()">{{ __('Reload the page') }}</a>
            @endif
            @guest
                <a class="btn btn--outline" href="{{ route('login') }}">{{ __('Log in') }}</a>
            @endguest
        </div>
    </div>
</main>
</body>
</html>
