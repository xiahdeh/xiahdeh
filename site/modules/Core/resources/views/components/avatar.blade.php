@props(['name', 'src' => null, 'size' => null])
<span {{ $attributes->class(['avatar', "avatar--{$size}" => $size]) }}>
    @if ($src)
        <img src="{{ $src }}" alt="" loading="lazy" decoding="async" width="96" height="96">
    @else
        <span aria-hidden="true">{{ \Modules\Core\Support\Format::initials($name) }}</span>
    @endif
</span>
