{{-- A collapsible block on the native <details> (no JavaScript): icon and title, a status tag, and a + / − on the right that says whether it is open. :open="true" opens it at first. --}}
@props(['title', 'icon' => null, 'tone' => null, 'tag' => null, 'meta' => null, 'open' => false])
<details {{ $attributes->class(['fold']) }} @if ($open) open @endif>
    <summary class="fold__head">
        @if ($icon)<span class="fold__icon"><x-ui::icon :name="$icon" /></span>@endif
        <span class="fold__title">{{ $title }}@if ($meta)<span class="fold__meta">{{ $meta }}</span>@endif</span>
        @if ($tag)<x-ui::chip :tone="$tone">{{ $tag }}</x-ui::chip>@endif
        <span class="fold__toggle" aria-hidden="true"></span>
    </summary>
    <div class="fold__body">{{ $slot }}</div>
</details>
