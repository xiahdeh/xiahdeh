{{-- The verdict of one rule as a tag, in the singular: Respected / Not respected / Not evaluated. A rule "to improve" is a not respected one, in orange. --}}
@props(['status'])
@php
    [$tone, $label] = match ($status) {
        'passed' => ['green', __('Respected')],
        'neutral' => [null, __('Not evaluated')],
        'average' => ['orange', __('Not respected')],
        default => ['red', __('Not respected')],
    };
@endphp
<span {{ $attributes->class(['chip', 'chip--'.$tone => $tone !== null]) }}>{{ $label }}</span>
