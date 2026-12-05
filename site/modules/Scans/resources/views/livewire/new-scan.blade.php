<div class="stack scans__new">
    <x-ui::card class="scans__hero">
        <div class="stack">
            <span class="scans__tag">{{ __('Web quality scanner') }}</span>
            <div>
                <h1>{{ __('Is your website of high quality?') }}</h1>
                <p class="muted">{{ $bulk ? __('Paste or type your websites: each one becomes an analysis, placed in the queue.') : __('Enter an address to get a quality score and an action plan.') }}</p>
            </div>

            {{-- One form for both modes, so they have the same width and the same places: the addresses (and the button), who gets the report, the anti-robot check, the switch. --}}
            <form method="post" wire:submit="submit" class="stack scans__fields" novalidate>
                <div class="scans__form">
                    @if ($bulk)
                        <x-ui::tags-input kind="url" :max="$maxBulk" :label="__('Website addresses')" name="addresses" :placeholder="'https://example.com'"
                            :hint="$isAdmin ? __('Press Enter after each address, or paste a whole list.') : __('Press Enter after each address, or paste a whole list of up to :max websites.', ['max' => $maxBulk])" />
                        <x-ui::button type="submit" icon="queue-list" target="submit">{{ __('Queue the analyses') }}</x-ui::button>
                    @else
                        <div class="field">
                            <label class="sr-only" for="f-address">{{ __('Site address') }}</label>
                            <div class="input-group">
                                <x-ui::icon name="globe-alt" />
                                <input id="f-address" name="address" type="text" inputmode="url" autocomplete="url" autofocus required class="input input--lg" placeholder="{{ 'https://example.com' }}" wire:model="address"
                                       aria-invalid="{{ $errors->has('address') ? 'true' : 'false' }}" @if ($errors->has('address')) aria-describedby="f-address-error" @endif>
                            </div>
                            @error('address')<p class="field__error" id="f-address-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <x-ui::button type="submit" icon="magnifying-glass" target="submit">{{ __('Analyse') }}</x-ui::button>
                    @endif
                </div>

                @if ($isAdmin && ! $bulk)
                    <x-ui::tags-input kind="email" :max="\Modules\Scans\Domain\Support\Recipients::MAX" :label="__('Send the report to')" name="recipients" :placeholder="__('name@example.com')" :hint="__('Optional: a prospect or a client. Press Enter after each address, or paste several: the report arrives by e-mail with its link.')" />
                @endif

                <x-ui::turnstile />

                <div class="scans__switch-form">
                    <x-ui::button variant="secondary" :icon="$bulk ? 'magnifying-glass' : 'queue-list'" wire:click="toggleBulk">{{ $bulk ? __('A single analysis') : __('Several analyses') }}</x-ui::button>
                </div>
            </form>
        </div>
    </x-ui::card>

    <ul class="scans__tags scans__tags--center" aria-label="{{ __('Tools used') }}">
        @foreach (['Axe', 'EcoIndex', 'Opquast', 'PageSpeed Insights', 'Security Headers'] as $tool)
            <li class="scans__chip">{{ $tool }}</li>
        @endforeach
    </ul>
</div>
