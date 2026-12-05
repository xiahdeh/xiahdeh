<div class="stack">
    <x-ui::section :title="__('Settings')" :subtitle="__('Manage the essentials of your account.')" group="settings" />
    <p class="muted">{{ __('Choose how you want to be told, for each kind of event. Account e-mails are always sent.') }}</p>

    <x-ui::card>
        <div class="prefs">
            <div class="prefs__row prefs__row--head">
                <span></span><strong>{{ __('App') }}</strong><strong>{{ __('E-mail') }}</strong>
            </div>
            @foreach ($categories as $key => $category)
                @include('notifications::partials.pref-row', ['key' => $key, 'category' => $category])
            @endforeach

            @if ($system !== [])
                <hr class="prefs__sep">
                <div class="prefs__group">
                    <strong>{{ __('System') }}</strong>
                    <p class="muted small">{{ __('Only administrators receive these.') }}</p>
                </div>
                @foreach ($system as $key => $category)
                    @include('notifications::partials.pref-row', ['key' => $key, 'category' => $category])
                @endforeach
            @endif
        </div>
    </x-ui::card>

    <x-ui::zone name="notifications.preferences" />
</div>
