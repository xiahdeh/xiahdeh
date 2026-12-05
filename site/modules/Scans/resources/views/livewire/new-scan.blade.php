<div class="stack scans__new">
    <x-ui::card class="scans__hero">
        <div class="stack">
            <span class="scans__tag">{{ __('Web quality scanner') }}</span>
            <div>
                <h1>{{ __('Is your website of high quality?') }}</h1>
                <p class="muted">{{ $bulk ? __('Paste or type your sites: each one becomes an analysis, queued after the others.') : __('Enter an address to get a score and an action plan.') }}</p>
            </div>

            @if ($bulk)
                <form method="post" wire:submit="startBulk" class="stack scans__fields" novalidate>
                    <x-ui::tags-input kind="url" :max="\Modules\Scans\Domain\Actions\StartScan::MAX_BULK" :label="__('Site addresses')" name="addresses" :placeholder="'https://example.com'" :hint="__('Press Enter after each address, or paste a whole list: it is split for you. Up to :max sites.', ['max' => \Modules\Scans\Domain\Actions\StartScan::MAX_BULK])" />
                    <div class="row scans__buttons">
                        <x-ui::button type="submit" icon="queue-list" target="startBulk">{{ __('Queue the analyses') }}</x-ui::button>
                        <x-ui::button variant="secondary" wire:click="toggleBulk">{{ __('A single site') }}</x-ui::button>
                    </div>
                </form>
            @else
                <form method="post" wire:submit="start" class="stack scans__fields" novalidate>
                    <div class="scans__form">
                        <div class="field">
                            <label class="sr-only" for="f-address">{{ __('Site address') }}</label>
                            <div class="input-group">
                                <x-ui::icon name="globe-alt" />
                                <input id="f-address" name="address" type="text" inputmode="url" autocomplete="url" autofocus required class="input input--lg" placeholder="{{ 'https://example.com' }}" wire:model="address"
                                       aria-invalid="{{ $errors->has('address') ? 'true' : 'false' }}" @if ($errors->has('address')) aria-describedby="f-address-error" @endif>
                            </div>
                        </div>
                        <x-ui::button type="submit" icon="magnifying-glass" target="start">{{ __('Analyse') }}</x-ui::button>
                    </div>
                    @error('address')<p class="field__error" id="f-address-error" role="alert">{{ $message }}</p>@enderror

                    @if ($isAdmin)
                        <div class="scans__more">
                            <x-ui::tags-input kind="email" :max="\Modules\Scans\Domain\Support\Recipients::MAX" :label="__('Send the report to')" name="recipients" :placeholder="__('name@example.com')" :hint="__('Optional: a prospect or a client. Press Enter after each address, or paste several: the report arrives by e-mail with its link.')" />
                            <x-ui::field type="select" :label="__('Report language')" name="locale" wire:model="locale" :options="['fr' => 'Français', 'en' => 'English']" />
                        </div>
                        <div><x-ui::button variant="ghost" size="sm" icon="queue-list" wire:click="toggleBulk">{{ __('Analyse several sites at once') }}</x-ui::button></div>
                    @endif
                </form>
            @endif
        </div>
    </x-ui::card>

    <ul class="chip-row" aria-label="{{ __('Tools used') }}">
        @foreach (['Axe', 'EcoIndex', 'Opquast', 'PageSpeed Insights', 'Security Headers'] as $tool)
            <li class="chip">{{ $tool }}</li>
        @endforeach
    </ul>
</div>
