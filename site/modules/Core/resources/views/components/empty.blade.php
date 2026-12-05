@props(['title', 'text' => null])
<div {{ $attributes->class('empty') }}>
    <img class="empty__logo" src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-logo.png') }}" alt="" loading="lazy" width="196" height="80">
    <p class="empty__title">{{ $title }}</p>
    @if ($text)<p>{{ $text }}</p>@endif
    {{ $slot }}
</div>
