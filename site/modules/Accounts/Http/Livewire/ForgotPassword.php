<?php

namespace Modules\Accounts\Http\Livewire;

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\Concerns\ChecksHumanity;

#[Layout('core::layouts.guest')]
class ForgotPassword extends Component
{
    use ChecksHumanity;

    public string $email = '';

    public bool $sent = false;

    public function send(): void
    {
        $this->validate(['email' => ['required', 'email']]);
        if (! $this->humanVerified()) {
            return;
        }

        $key = 'forgot:'.request()->ip();
        if (! RateLimiter::tooManyAttempts($key, 5)) {
            RateLimiter::hit($key, 600);
            Password::sendResetLink(['email' => mb_strtolower($this->email)]);
        }

        // Same answer whether or not the address exists: no account enumeration.
        $this->sent = true;
    }

    public function render()
    {
        return view('accounts::livewire.forgot-password')->title(__('Forgot password'));
    }
}
