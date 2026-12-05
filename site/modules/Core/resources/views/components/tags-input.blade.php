@props([
    'label' => null,
    'hideLabel' => false,   // keep the label for assistive technology only
    'name',                  // the Livewire property that receives the chips, one per line
    'kind' => 'email',       // email | url
    'max' => 10,
    'hint' => null,
    'placeholder' => null,
    'initial' => '',         // the chips at first display (text, one per line)
])
@php
    $error = $errors->first($name);
    $id = 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $describedBy = trim(($error ? $id.'-error' : ($hint ? $id.'-hint' : '')).' '.$id.'-help');
@endphp
<div {{ $attributes->only('class')->class('field') }}>
    @if ($label)<label @class(['field__label', 'sr-only' => $hideLabel]) id="{{ $id }}-label" for="{{ $id }}">{{ $label }}</label>@endif

    {{-- wire:ignore: the chips live in the browser (Alpine); Livewire only receives the hidden value. --}}
    <div class="tags" wire:ignore x-data="tagsInput" x-on:click="focusInput" role="group" @if ($label) aria-labelledby="{{ $id }}-label" @endif
         data-kind="{{ $kind }}" data-max="{{ $max }}" data-initial="{{ $initial }}"
         data-invalid="{{ $kind === 'email' ? __('This does not look like an e-mail address. Fix it, then press Enter.') : __('This does not look like a site address. Fix it, then press Enter.') }}"
         data-too-many="{{ __('At most :max entries.', ['max' => $max]) }}"
         data-added="{{ __(':count added.') }}" data-removed="{{ __(':item removed.') }}">
        <input type="hidden" x-ref="value" wire:model="{{ $name }}">
        <ul class="tags__list" x-show="hasItems" x-cloak>
            <template x-for="(item, index) in items" :key="item">
                <li class="tags__chip">
                    <span x-text="item"></span>
                    <button type="button" class="tags__remove" x-bind:data-index="index" x-on:click.stop="remove" aria-label="{{ __('Remove') }}" title="{{ __('Remove') }}"><x-ui::icon name="x-mark" /></button>
                </li>
            </template>
        </ul>
        <input id="{{ $id }}" x-ref="input" x-model="draft" x-on:keydown="keydown" x-on:paste="paste" x-on:blur="commit" x-on:input="typed"
               type="{{ $kind === 'email' ? 'email' : 'text' }}" @if ($kind === 'email') multiple @endif inputmode="{{ $kind === 'email' ? 'email' : 'url' }}" autocomplete="off" autocapitalize="off" spellcheck="false"
               class="tags__input" placeholder="{{ $placeholder }}" x-bind:disabled="isFull" aria-describedby="{{ $describedBy }}" aria-invalid="{{ $error ? 'true' : 'false' }}">
        <p class="sr-only" aria-live="polite" x-text="announce"></p>
        <p class="field__error" x-show="message !== ''" x-cloak x-text="message" role="alert"></p>
    </div>

    <p class="sr-only" id="{{ $id }}-help">{{ __('Type an entry then press Enter, or paste a list. Backspace in the empty field removes the last one.') }}</p>
    @if ($hint && ! $error)<p class="field__hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="field__error" id="{{ $id }}-error" role="alert">{{ $error }}</p>@endif
</div>
