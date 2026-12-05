<x-ui::card :title="__('Password')" icon="lock-closed">
    <form method="post" wire:submit="save" class="stack" novalidate>
        <x-ui::field :label="__('Current password')" name="current_password" type="password" wire:model="current_password" autocomplete="current-password" required />
        <div class="form-grid">
            <x-ui::field :label="__('New password')" name="password" type="password" wire:model="password" autocomplete="new-password" required />
            <x-ui::field :label="__('Confirm password')" name="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" required />
        </div>
        <div><x-ui::button icon="key" type="submit" target="save">{{ __('Change my password') }}</x-ui::button></div>
    </form>
</x-ui::card>
