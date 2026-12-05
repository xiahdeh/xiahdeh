@props(['icon', 'label', 'href' => null, 'active' => false, 'solid' => false, 'counter' => null, 'square' => false, 'variant' => null])   {{-- variant: primary | danger | star (the colour tells what the button does) --}}
@php
    $classes = 'icon-btn'.($counter !== null ? ' icon-btn--counter' : '').($square ? ' icon-btn--square' : '').($variant ? " icon-btn--{$variant}" : '');
    $spoken = $label.($counter ? ' ('.($counter > 99 ? '99+' : $counter).')' : '');   // the badge is hidden from screen readers: its number goes in the name
@endphp
@if ($href)
    <a href="{{ $href }}" title="{{ $label }}" aria-label="{{ $spoken }}" {{ $attributes->class([$classes, 'is-active' => $active]) }}>
        <x-ui::icon :name="$icon" :solid="$solid" />
        @if ($counter)<span class="counter" aria-hidden="true">{{ $counter > 99 ? '99+' : $counter }}</span>@endif
    </a>
@else
    <button type="button" title="{{ $label }}" aria-label="{{ $spoken }}" {{ $attributes->class([$classes, 'is-active' => $active]) }}>
        <x-ui::icon :name="$icon" :solid="$solid" />
        @if ($counter)<span class="counter" aria-hidden="true">{{ $counter > 99 ? '99+' : $counter }}</span>@endif
    </button>
@endif
