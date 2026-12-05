{{-- The Cloudflare Turnstile check of a Livewire form: the answer goes to the `turnstile` property (verified by the server). Nothing is shown without keys. --}}
@props(['name' => 'turnstile'])
@if (\Modules\Core\Support\Turnstile::enabled())
    <div class="turnstile" wire:ignore x-data="turnstile" x-on:turnstile-reset.window="reset"
         data-sitekey="{{ \Modules\Core\Support\Turnstile::siteKey() }}" data-language="{{ app()->getLocale() }}" data-nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        <input type="hidden" x-ref="token" wire:model="{{ $name }}">
        <div x-ref="widget"></div>
    </div>
    @error($name)<p class="field__error" role="alert">{{ $message }}</p>@enderror
@endif
