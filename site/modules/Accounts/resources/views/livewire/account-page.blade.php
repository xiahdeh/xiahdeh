<div class="stack">
    <x-ui::section :title="__('Settings')" :subtitle="__('Manage the essentials of your account.')" group="settings" />

    <x-ui::card :title="__('Profile')" icon="user-circle">
        <form method="post" wire:submit="save" class="stack" novalidate>
            <x-ui::field :label="__('Name')" name="name" wire:model="name" autocomplete="name" required />
            <div><x-ui::button icon="check" type="submit" target="save">{{ __('Save') }}</x-ui::button></div>
        </form>
    </x-ui::card>

    <x-ui::card :title="__('Sign-in e-mail')" icon="envelope">
        <form method="post" wire:submit="requestEmailChange" class="stack" novalidate>
            <p class="muted">{{ __('Your current address is :email. A link is sent to the new one to confirm it, and we warn your current address.', ['email' => auth()->user()->email]) }}</p>
            @if ($pendingEmail)
                <x-ui::alert tone="info">
                    {{ __('Waiting for the confirmation of :email.', ['email' => $pendingEmail]) }}
                    <x-ui::button icon="x-mark" type="button" variant="secondary" size="sm" wire:click="cancelEmailChange">{{ __('Cancel the change') }}</x-ui::button>
                </x-ui::alert>
            @endif
            <div class="form-grid">
                <x-ui::field type="email" :label="__('New e-mail address')" name="newEmail" wire:model="newEmail" autocomplete="email" required />
                <x-ui::field type="password" :label="__('Confirm with your password')" name="emailPassword" wire:model="emailPassword" autocomplete="current-password" required />
            </div>
            <div><x-ui::button type="submit" target="requestEmailChange" icon="paper-airplane">{{ __('Send the confirmation link') }}</x-ui::button></div>
        </form>
    </x-ui::card>

    <livewire:accounts.password-form />

    <x-ui::card :title="__('Sign-in code')" icon="shield-check">
        <div class="stack">
            @if ($isAdministrator)
                <p>{{ __('A code sent to your e-mail address is asked at every sign-in: it protects the administrator account.') }}</p>
            @elseif ($twoFactor)
                <p>{{ __('A code sent to your e-mail address is asked at every sign-in.') }}</p>
                <x-ui::field type="password" :label="__('Confirm with your password')" name="twoFactorPassword" wire:model="twoFactorPassword" autocomplete="current-password" :hint="__('Needed to turn the code off.')" />
                <div><x-ui::button icon="lock-open" variant="outline" wire:click="setTwoFactor(false)" target="setTwoFactor">{{ __('Turn the code off') }}</x-ui::button></div>
            @else
                <p>{{ __('Add a code sent to your e-mail address at every sign-in, to protect your account.') }}</p>
                <div><x-ui::button icon="shield-check" wire:click="setTwoFactor(true)" target="setTwoFactor">{{ __('Turn the code on') }}</x-ui::button></div>
            @endif
        </div>
    </x-ui::card>

    <x-ui::card :title="__('Download my data')" icon="arrow-down-tray">
        <form method="post" wire:submit="export" class="stack" novalidate>
            <p class="muted">{{ __('A file with your account, your notification choices, your analyses and your schedules.') }}</p>
            <x-ui::field type="password" :label="__('Confirm with your password')" name="exportPassword" wire:model="exportPassword" autocomplete="current-password" required />
            <div><x-ui::button type="submit" variant="outline" target="export" icon="arrow-down-tray">{{ __('Download my data') }}</x-ui::button></div>
        </form>
    </x-ui::card>

    <x-ui::card :title="__('Delete my account')" icon="trash">
        <form method="post" wire:submit="delete" class="stack" novalidate>
            <x-ui::alert tone="warning">{{ __('This is permanent. Your account, your analyses, your schedules and your notifications are deleted, and nothing is kept.') }}</x-ui::alert>
            <x-ui::field type="password" :label="__('Confirm with your password')" name="deletePassword" wire:model="deletePassword" autocomplete="current-password" required />
            <div class="field">
                <x-ui::switch :label="__('I understand that this cannot be undone')" wire:model="confirmDelete" />
                @error('confirmDelete')<p class="field__error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div><x-ui::button type="submit" variant="danger" target="delete" icon="trash">{{ __('Delete my account for good') }}</x-ui::button></div>
        </form>
    </x-ui::card>
</div>
