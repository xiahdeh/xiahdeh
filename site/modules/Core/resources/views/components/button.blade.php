@props([
    'variant' => 'primary',   // primary | secondary | outline | danger | ghost
    'size' => null,           // sm
    'href' => null,
    'icon' => null,
    'type' => 'button',
    'block' => false,
    'target' => null,         // Livewire action name that drives the loading state
])
@php
    $classes = 'btn'
        .($variant !== 'primary' ? " btn--{$variant}" : '')
        .($size ? " btn--{$size}" : '')
        .($block ? ' btn--block' : '');
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-ui::icon :name="$icon" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }} @if ($target) wire:loading.attr="disabled" wire:target="{{ $target }}" @endif>
        @if ($icon)<x-ui::icon :name="$icon" />@endif
        {{ $slot }}
        @if ($target)<span class="btn__spinner" wire:loading.delay.inline-block wire:target="{{ $target }}" aria-hidden="true"></span>@endif
    </button>
@endif
