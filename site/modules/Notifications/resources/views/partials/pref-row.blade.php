{{-- One category with its two switches. $key, $category. --}}
<div class="prefs__row" wire:key="pref-{{ $key }}">
    <div>
        <strong>{{ __($category['label']) }}</strong>
        @if ($category['description'])<p class="muted small">{{ __($category['description']) }}</p>@endif
    </div>
    <x-ui::switch :label="__($category['label']).' – '.__('App')" hide-label class="prefs__switch" wire:model.live="prefs.{{ $key }}.app" />
    <x-ui::switch :label="__($category['label']).' – '.__('E-mail')" hide-label class="prefs__switch" wire:model.live="prefs.{{ $key }}.email" />
</div>
