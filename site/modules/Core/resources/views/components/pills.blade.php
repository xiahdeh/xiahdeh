@props([
    'name',
    'options' => [],        // value => label
    'multiple' => false,    // checkboxes (array model) instead of radios
    'label' => null,
    'required' => false,
    'hint' => null,
    'disabled' => false,
])
@php
    $error = $errors->first($name);
    $model = $attributes->whereStartsWith('wire:model');
@endphp
<fieldset class="field" style="border:0;padding:0;margin:0;min-width:0">
    @if ($label)
        <legend class="field__label" style="padding:0;margin-bottom:var(--spacer-0-50)">{{ $label }}@if ($required) <span class="req" aria-hidden="true">*</span>@endif</legend>
    @endif
    <div {{ $attributes->only('class')->class('pills') }}>
        @foreach ($options as $value => $text)
            <label class="pill">
                <input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" value="{{ $value }}" {{ $model }} @disabled($disabled)>
                <span>{{ $text }}</span>
            </label>
        @endforeach
    </div>
    @if ($hint && ! $error)<p class="field__hint">{{ $hint }}</p>@endif
    @if ($error)<p class="field__error" role="alert">{{ $error }}</p>@endif
</fieldset>