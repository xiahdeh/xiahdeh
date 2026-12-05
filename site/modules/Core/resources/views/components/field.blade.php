@props([
    'label' => null,
    'name',
    'type' => 'text',        // text | email | password | tel | number | date | time | select | textarea
    'options' => [],         // for select: value => label
    'required' => false,
    'hint' => null,
    'placeholder' => null,
    'suffix' => null,        // unit shown after the control: "€", "m²"
])
@php
    $error = $errors->first($name);
    $id = 'f-'.str_replace(['.', '[', ']'], '-', $name);
    // `class` goes on the wrapper (layout helpers like span-2), everything else on the control.
    // The hint or the error is read with the field (aria-describedby); an invalid field says so.
    $describedBy = $error ? $id.'-error' : ($hint ? $id.'-hint' : null);
    $control = $attributes->except('class')->whereDoesntStartWith('wire:model')->merge(['id' => $id, 'name' => $name, 'aria-invalid' => $error ? 'true' : 'false', 'aria-describedby' => $describedBy, 'aria-required' => $required ? 'true' : null]);
    $model = $attributes->whereStartsWith('wire:model');
@endphp
<div {{ $attributes->only('class')->class('field') }}>
    @if ($label)
        <label class="field__label" for="{{ $id }}">{{ $label }}@if ($required) <span class="req" aria-hidden="true">*</span>@endif</label>
    @endif

    @if ($type === 'select')
        <select {{ $control->class('select') }} {{ $model }} @required($required)>
            @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}">{{ $text }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea {{ $control->class('textarea') }} {{ $model }} placeholder="{{ $placeholder }}" @required($required)></textarea>
    @elseif ($type === 'password')
        {{-- The eye shows or hides what is typed; the labels travel as data attributes (the CSP build of Alpine reads no literals) --}}
        <div class="input-affix" x-data="passwordToggle" data-show="{{ __('Show password') }}" data-hide="{{ __('Hide password') }}">
            <input type="password" x-bind:type="inputType" {{ $control->class('input') }} {{ $model }} placeholder="{{ $placeholder }}" @required($required)>
            <button type="button" class="input-affix__toggle" x-on:click="toggle" x-bind:aria-label="toggleLabel" x-bind:title="toggleLabel">
                <span x-show="isHidden"><x-ui::icon name="eye" /></span>
                <span x-show="isShown"><x-ui::icon name="eye-slash" /></span>
            </button>
        </div>
    @elseif ($suffix)
        <div class="input-affix">
            <input type="{{ $type }}" {{ $control->class('input') }} {{ $model }} placeholder="{{ $placeholder }}" @required($required)>
            <span class="input-affix__suffix" aria-hidden="true">{{ $suffix }}</span>
        </div>
    @else
        <input type="{{ $type }}" {{ $control->class('input') }} {{ $model }} placeholder="{{ $placeholder }}" @required($required)>
    @endif

    @if ($hint && ! $error)<p class="field__hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="field__error" id="{{ $id }}-error" role="alert">{{ $error }}</p>@endif
</div>
