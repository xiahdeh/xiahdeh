@component('core::layouts.embed', ['title' => __('Analyse your website')])
    <div class="stack scans__new">
        <x-ui::card class="scans__hero">
            <div class="stack">
                <span class="scans__tag">{{ __('Web quality scanner') }}</span>
                <div>
                    <h1>{{ __('Is your website of high quality?') }}</h1>
                    <p class="muted">{{ __('Enter your address and your e-mail: you get a score, an action plan and the report by e-mail.') }}</p>
                </div>

                <form method="post" action="{{ route('visitor.store') }}" class="stack" novalidate>
                    @csrf
                    @if ($section)<input type="hidden" name="section" value="{{ $section }}">@endif
                    <x-ui::field :label="__('Site address')" name="address" type="text" inputmode="url" autocomplete="url" placeholder="{{ 'https://example.com' }}" :value="old('address')" required />
                    <x-ui::field :label="__('Your e-mail')" name="email" type="email" autocomplete="email" :value="old('email')" required />

                    <div class="field">
                        <label class="check" for="f-consent">
                            <input id="f-consent" type="checkbox" name="consent" value="1" @checked(old('consent')) required aria-invalid="{{ $errors->has('consent') ? 'true' : 'false' }}">
                            <span>{{ __('I agree to receive the report of this analysis at this e-mail address. It will not be used for anything else.') }}</span>
                        </label>
                        @error('consent')<p class="field__error" role="alert">{{ $message }}</p>@enderror
                    </div>

                    @if ($siteKey)
                        <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-language="{{ app()->getLocale() }}"></div>
                        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
                    @else
                        <x-ui::alert tone="warning">{{ __('The analysis is not available right now. Try again later.') }}</x-ui::alert>
                    @endif
                    @error('turnstile')<p class="field__error" role="alert">{{ $message }}</p>@enderror

                    <x-ui::button type="submit" icon="magnifying-glass" :disabled="! $siteKey">{{ __('Analyse') }}</x-ui::button>
                </form>
            </div>
        </x-ui::card>

        <ul class="scans__tags scans__tags--center" aria-label="{{ __('Tools used') }}">
            @foreach (['Axe', 'EcoIndex', 'Opquast', 'GreenIT', 'PageSpeed Insights', 'Security Headers'] as $tool)
                <li class="scans__chip">{{ $tool }}</li>
            @endforeach
        </ul>
    </div>
@endcomponent
