<?php

namespace Modules\Accounts\Http\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\LoginChallenge;
use Modules\Accounts\Domain\Support\Registration;
use Modules\Core\Support\Concerns\ChecksHumanity;

/** Sign in: e-mail and password, then (administrators, and whoever asked for it) the code sent by e-mail. */
#[Layout('core::layouts.guest')]
class Login extends Component
{
    use ChecksHumanity;

    public string $email = '';

    public string $password = '';

    public bool $remember = true;

    /** The code of the second step. */
    public string $code = '';

    /** Is the code step showing? Re-read from the session on every request: the browser cannot switch it. */
    private function waitingForCode(): bool
    {
        return LoginChallenge::pending();
    }

    public function login()
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);
        if (! $this->humanVerified()) {
            return null;
        }

        // Two limits on failures: 5 a minute for one address from one place, and 20 per 10 minutes for one place
        // whatever the address (somebody trying many accounts from the same connection).
        $key = 'login:'.Str::lower($this->email).'|'.request()->ip();
        $ipKey = 'login-ip:'.request()->ip();
        foreach ([$key => 5, $ipKey => 20] as $limited => $max) {
            if (RateLimiter::tooManyAttempts($limited, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($limited)]),
                ]);
            }
        }

        $credentials = ['email' => Str::lower($this->email), 'password' => $this->password];
        // The password is checked without signing in: with a second step the user is signed in only once the code is right.
        if (! Auth::validate($credentials)) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($ipKey, 600);

            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }

        $user = User::query()->where('email', $credentials['email'])->first();
        if ($user === null || ! $user->canUseApp()) {
            throw ValidationException::withMessages(['email' => $user?->status === MemberStatus::Pending
                ? __('Your account is waiting for approval. You will receive an e-mail once it is active.')
                : __('Your account is not active. Contact us if you think this is a mistake.')]);
        }

        RateLimiter::clear($key);
        if (LoginChallenge::requiredFor($user)) {
            LoginChallenge::start($user, $this->remember);
            $this->reset('password', 'code');

            return null;
        }

        return $this->signIn($user, $this->remember);
    }

    public function verify()
    {
        $this->validate(['code' => ['required', 'string', 'max:12']], attributes: ['code' => __('code')]);
        $ipKey = 'login-code-ip:'.request()->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 20)) {
            throw ValidationException::withMessages(['code' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($ipKey)])]);
        }
        RateLimiter::hit($ipKey, 600);

        $result = LoginChallenge::verify($this->code);
        if ($result === null) {
            $this->code = '';
            throw ValidationException::withMessages(['code' => $this->waitingForCode()
                ? __('This code is not right. Check the e-mail and try again.')
                : __('This code has expired or too many tries were made. Sign in again.')]);
        }

        return $this->signIn($result['user'], $result['remember']);
    }

    public function resend(): void
    {
        $sent = LoginChallenge::resend();
        $this->dispatch('toast', message: $sent ? __('A new code was sent.') : __('Wait a minute before asking for another code.'), type: $sent ? 'success' : 'warning');
    }

    public function restart(): void
    {
        LoginChallenge::forget();
        $this->reset('password', 'code');
    }

    private function signIn(User $user, bool $remember)
    {
        Auth::login($user, $remember);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        // Full page load: the layout and the CSRF token change with the session.
        return redirect()->intended(route('home'));
    }

    public function render()
    {
        return view('accounts::livewire.login', ['waitingForCode' => $this->waitingForCode(), 'codeEmail' => LoginChallenge::user()?->email, 'registrationOpen' => Registration::isOpen()])->title(__('Log in'));
    }
}
