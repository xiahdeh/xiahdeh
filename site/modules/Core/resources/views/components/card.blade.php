@props(['title' => null, 'icon' => null, 'tint' => false, 'flat' => false])
<section {{ $attributes->class(['card', 'card--tint' => $tint, 'card--flat' => $flat]) }}>
    @if ($title || isset($action))
        <header class="card__head">
            @if ($icon)<span class="card__icon"><x-ui::icon :name="$icon" /></span>@endif
            @if ($title)<h2 class="card__title">{{ $title }}</h2>@endif
            @isset($action)<div class="card__action">{{ $action }}</div>@endisset
        </header>
    @endif
    {{ $slot }}
</section>
