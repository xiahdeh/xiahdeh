@props(['tone' => 'gray', 'label'])   {{-- A small coloured bubble before a name: the state, without a badge. Tones: green | red | primary | orange | gray. --}}
<span {{ $attributes->class(['scans__bubble', 'scans__bubble--'.$tone]) }} role="img" aria-label="{{ $label }}" title="{{ $label }}"></span>
