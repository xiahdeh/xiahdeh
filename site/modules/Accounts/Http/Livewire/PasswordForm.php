<?php

namespace Modules\Accounts\Http\Livewire;

use Illuminate\Validation\Rules\Password;
use Livewire\Component;
use Modules\Core\Support\Attempts;

class PasswordForm extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(): void
    {
        // Same counter as the other password checks of the account (export, deletion).
        Attempts::limit('password-check:'.auth()->id(), 5, 600, 'current_password');
        $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        auth()->user()->update(['password' => $this->password]);
        // Other sessions and remember-me cookies stop working.
        auth()->logoutOtherDevices($this->password);
        Attempts::clear('password-check:'.auth()->id());

        $this->reset(['current_password', 'password', 'password_confirmation']);
        $this->dispatch('toast', message: __('Password updated.'), type: 'success');
    }

    public function render()
    {
        return view('accounts::livewire.password-form');
    }
}
