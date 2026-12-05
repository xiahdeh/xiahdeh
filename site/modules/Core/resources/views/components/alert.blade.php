@props(['tone' => null])
<div role="{{ in_array($tone, ['error', 'warning'], true) ? 'alert' : 'status' }}" {{ $attributes->class(['alert', "alert--{$tone}" => $tone]) }}>{{ $slot }}</div>
