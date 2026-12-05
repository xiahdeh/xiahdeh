<div class="stack">
    <x-ui::card>
        <div class="stack">
            @if ($waitingForCode)
                <div>
                    <h1>{{ __('Check your e-mail') }}</h1>
                    <p class="muted">{{ __('We sent a 6-digit code to :email.', ['email' => $codeEmail]) }}</p>
                </div>

                <form method="post" wire:submit="verify" class="stack" novalidate>
                    <x-ui::field :label="__('Code')" name="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" autofocus required />
                    <x-ui::button icon="check" type="submit" block target="verify">{{ __('Verify') }}</x-ui::button>
                </form>

                <div class="auth-links">
                    <button type="button" class="link-button" wire:click="resend">{{ __('Send a new code') }}</button>
                    <button type="button" class="link-button" wire:click="restart">{{ __('Use another account') }}</button>
                </div>
            @else
                <div>
                    <h1>{{ __('Welcome back') }}</h1>
                    <p class="muted">{{ __('Sign in to reach your scans and reports.') }}</p>
                </div>

                @if (session('toast'))
                    <x-ui::alert tone="success">{{ session('toast') }}</x-ui::alert>
                @endif

                <form method="post" wire:submit="login" class="stack" novalidate>
                    <x-ui::field label="{{ __('E-mail') }}" name="email" type="email" wire:model="email" autocomplete="email" autofocus required />
                    <x-ui::field label="{{ __('Password') }}" name="password" type="password" wire:model="password" autocomplete="current-password" required />
                    <x-ui::switch :label="__('Keep me signed in')" wire:model="remember" />
                    <x-ui::turnstile />
                    <x-ui::button icon="arrow-right-on-rectangle" type="submit" block target="login">{{ __('Log in') }}</x-ui::button>
                </form>

                <div class="auth-links">
                    <a href="{{ route('password.request') }}" wire:navigate>{{ __('Forgot your password?') }}</a>
                    @if ($registrationOpen)<a href="{{ route('register') }}" wire:navigate>{{ __('Create an account') }}</a>@endif
                </div>
            @endif
        </div>
    </x-ui::card>
</div>