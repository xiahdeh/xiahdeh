<x-ui::card>
    <div class="stack">
        <div>
            <h1>{{ __('Forgot your password?') }}</h1>
            <p class="muted">{{ __('Enter your e-mail, we will send you a link to choose a new one.') }}</p>
        </div>

        @if ($sent)
            <x-ui::alert tone="success">{{ __('If an account exists for this address, a link has been sent.') }}</x-ui::alert>
        @else
            <form method="post" wire:submit="send" class="stack" novalidate>
                <x-ui::field :label="__('E-mail')" name="email" type="email" wire:model="email" autocomplete="email" autofocus required />
                <x-ui::turnstile />
                <x-ui::button icon="paper-airplane" type="submit" block target="send">{{ __('Send the link') }}</x-ui::button>
            </form>
        @endif

        <p class="auth-links"><a href="{{ route('login') }}" wire:navigate>{{ __('Back to sign in') }}</a></p>
    </div>
</x-ui::card>
