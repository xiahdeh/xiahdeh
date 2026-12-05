{{-- Extension point: renders what other modules contribute to this slot (each in isolation). --}}
@props(['name', 'context' => []])
{!! app(\Modules\Core\Support\Slots::class)->render($name, $context) !!}
