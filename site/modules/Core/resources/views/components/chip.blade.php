@props(['tone' => null, 'icon' => null])
<span {{ $attributes->class(['chip', "chip--{$tone}" => $tone]) }}>
    @if ($icon)<x-ui::icon :name="$icon" />@endif
    {{ $slot }}
</span>
