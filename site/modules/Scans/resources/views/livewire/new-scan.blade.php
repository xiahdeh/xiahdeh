<div class="stack scans__new">
    <x-ui::card class="scans__hero">
        <div class="stack">
            <span class="scans__tag">{{ __('Web quality scanner') }}</span>
            <div>
                <h1>{{ __('Is your website of high quality?') }}</h1>
                <p class="muted">{{ __('Analyse one or several websites to get a quality score and an action plan.') }}</p>
            </div>

            <nav class="segmented" role="tablist" aria-label="{{ __('Number of analyses') }}">
                <button type="button" id="new-scan-single" role="tab" aria-selected="{{ $bulk ? 'false' : 'true' }}" aria-controls="new-scan-panel" @class(['is-active' => ! $bulk]) wire:click="setBulk(false)">{{ __('One analysis') }}</button>
                <button type="button" id="new-scan-bulk" role="tab" aria-selected="{{ $bulk ? 'true' : 'false' }}" aria-controls="new-scan-panel" @class(['is-active' => $bulk]) wire:click="setBulk(true)">{{ __('Several analyses') }}</button>
            </nav>

            {{-- One form for both modes, so switching changes nothing but the field of addresses: the addresses and the button, who gets the report, the anti-robot check. The labels are for assistive technology only (the placeholders say it to everybody else). --}}
            <form method="post" wire:submit="submit" class="stack scans__fields" role="tabpanel" id="new-scan-panel" aria-labelledby="{{ $bulk ? 'new-scan-bulk' : 'new-scan-single' }}" novalidate>
                <div class="scans__form">
                    @if ($bulk)
                        <x-ui::tags-input kind="url" :max="$maxBulk" :label="__('Website addresses')" :hide-label="true" name="addresses" :placeholder="'https://example.com'" :hint="__('Press Enter after each website, or paste a whole list.')" />
                    @else
                        <div class="field">
                            <label class="sr-only" for="f-address">{{ __('Site address') }}</label>
                            <input id="f-address" name="address" type="text" inputmode="url" autocomplete="url" autofocus required class="input input--lg" placeholder="{{ 'https://example.com' }}" wire:model="address"
                                   aria-invalid="{{ $errors->has('address') ? 'true' : 'false' }}" @if ($errors->has('address')) aria-describedby="f-address-error" @endif>
                            @error('address')<p class="field__error" id="f-address-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <x-ui::button type="submit" icon="magnifying-glass" target="submit">{{ __('Analyse') }}</x-ui::button>
                </div>

                @if ($isAdmin)
                    <x-ui::tags-input kind="email" :max="\Modules\Scans\Domain\Support\Recipients::MAX" :label="__('Send the report to')" :hide-label="true" name="recipients" :placeholder="__('Send the report to')" :hint="__('Press Enter after each e-mail address, or paste a whole list.')" />
                @endif

                <x-ui::turnstile />
            </form>
        </div>
    </x-ui::card>

    <div class="scans__basis">
        <span id="scans-basis">{{ __('The analysis is based on:') }}</span>
        <ul class="scans__tags" aria-labelledby="scans-basis">
            @foreach (['Axe', 'EcoIndex', 'Opquast', 'PageSpeed Insights', 'Security Headers'] as $tool)
                <li class="scans__chip">{{ $tool }}</li>
            @endforeach
        </ul>
    </div>
</div>
