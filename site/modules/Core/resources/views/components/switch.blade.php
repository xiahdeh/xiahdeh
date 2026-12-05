@props(['label', 'name' => null, 'hideLabel' => false])
<label {{ $attributes->only('class')->merge(['class' => 'switch']) }}>
    <input type="checkbox" @if ($name) name="{{ $name }}" @endif {{ $attributes->whereStartsWith('wire:model') }}>
    <span class="switch__track" aria-hidden="true"></span>
    <span @class(['sr-only' => $hideLabel])>{{ $label }}</span>
</label>
