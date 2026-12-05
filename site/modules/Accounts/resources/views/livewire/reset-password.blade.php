<x-ui::card>
    <div class="stack">
        <h1>{{ __('Choose a new password') }}</h1>
        <form method="post" wire:submit="reset_password" class="stack" novalidate>
            <x-ui::field :label="__('E-mail')" name="email" type="email" wire:model="email" autocomplete="email" required />
            <x-ui::field :label="__('New password')" name="password" type="password" wire:model="password" autocomplete="new-password" :hint="__('At least 10 characters with letters and numbers.')" required />
            <x-ui::field :label="__('Confirm password')" name="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" required />
            <x-ui::button icon="check" type="submit" block target="reset_password">{{ __('Save') }}</x-ui::button>
        </form>
    </div>
</x-ui::card>
