<div class="stack">
    <x-ui::card>
        <div class="stack">
            @if ($sent)
                <div>
                    <h1>{{ __('Request received') }}</h1>
                    <p class="muted">{{ __('Your account will be activated once it is approved. You will receive an e-mail.') }}</p>
                </div>
                <a href="{{ route('login') }}" wire:navigate>{{ __('Back to sign in') }}</a>
            @else
                <div>
                    <h1>{{ __('Create an account') }}</h1>
                    <p class="muted">{{ __('Your account is checked before it can be used.') }}</p>
                </div>
                <form method="post" wire:submit="register" class="stack" novalidate>
                    <x-ui::field :label="__('Name')" name="name" wire:model="name" autocomplete="name" required />
                    <x-ui::field type="email" :label="__('E-mail')" name="email" wire:model="email" autocomplete="email" required />
                    <x-ui::field type="password" :label="__('Password')" name="password" wire:model="password" autocomplete="new-password" required />
                    <x-ui::field type="password" :label="__('Confirm the password')" name="passwordConfirmation" wire:model="passwordConfirmation" autocomplete="new-password" required />
                    <div class="sr-only" aria-hidden="true"><label>{{ __('Leave this field empty') }}<input type="text" name="website" tabindex="-1" autocomplete="off" wire:model="website"></label></div>
                    <x-ui::turnstile />
                    <x-ui::button icon="user-plus" type="submit" block target="register">{{ __('Ask for an account') }}</x-ui::button>
                </form>
                <div class="auth-links"><a href="{{ route('login') }}" wire:navigate>{{ __('Already have an account? Sign in') }}</a></div>
            @endif
        </div>
    </x-ui::card>
</div>