@props(['scan' => null, 'tone' => 'gray', 'label' => ''])   {{-- A small coloured bubble before a name: the state, without a badge. Give a `scan` (its state tells the tone and the label) or a tone (green | red | primary | orange | gray) and a label. --}}
@php
    if ($scan !== null) {
        [$tone, $label] = match ($scan['status'] ?? null) {
            'queued' => ['orange', __('Queued')],
            'running' => ['primary', __('Running').' '.(int) ($scan['progress'] ?? 0).' %'],
            'done' => ['green', __('Done')],
            'canceled' => ['gray', __('Canceled')],
            default => ['red', __('Failed')],
        };
    }
@endphp
<span {{ $attributes->class(['scans__bubble', 'scans__bubble--'.$tone]) }} role="img" aria-label="{{ $label }}" title="{{ $label }}"></span>
