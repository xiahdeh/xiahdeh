<?php

namespace Modules\Accounts\Domain\Support;

use Illuminate\Support\Facades\Mail;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Mail\LoginCodeMail;

/**
 * The second step of signing in: a 6-digit code sent to the user's e-mail address. The password was right but the user is
 * not signed in yet: the pending step lives in the session (the code only as a salted hash), expires after 10 minutes
 * and allows 5 wrong tries. Administrators always go through it; other users when they asked for it in their account.
 */
final class LoginChallenge
{
    private const SESSION_KEY = 'login.challenge';

    public const LIFETIME_SECONDS = 600;

    public const MAX_TRIES = 5;

    public const MAX_SENDS = 3;

    public const RESEND_AFTER_SECONDS = 60;

    public static function requiredFor(User $user): bool
    {
        return $user->two_factor_email || ($user->isAdministrator() && config('xiahdeh.two_factor.administrators'));
    }

    /** Sends a first code and remembers the pending step. */
    public static function start(User $user, bool $remember): void
    {
        session()->put(self::SESSION_KEY, ['user' => $user->id, 'remember' => $remember, 'expires' => now()->getTimestamp() + self::LIFETIME_SECONDS, 'tries' => 0, 'sends' => 0, 'sentAt' => 0, 'salt' => '', 'hash' => '']);
        self::send($user);
    }

    /** Is a code step pending (and not expired)? */
    public static function pending(): bool
    {
        $step = session(self::SESSION_KEY);

        return is_array($step) && $step['expires'] > now()->getTimestamp();
    }

    public static function user(): ?User
    {
        $step = session(self::SESSION_KEY);

        return is_array($step) && $step['expires'] > now()->getTimestamp() ? User::query()->find($step['user']) : null;
    }

    /** Sends a new code. False when it is too soon or too many were sent already. */
    public static function resend(): bool
    {
        $step = session(self::SESSION_KEY);
        $user = self::user();
        if ($user === null || $step['sends'] >= self::MAX_SENDS || now()->getTimestamp() - $step['sentAt'] < self::RESEND_AFTER_SECONDS) {
            return false;
        }
        self::send($user);

        return true;
    }

    /**
     * Checks a typed code. Returns the user to sign in and `remember` flag when it is right, null otherwise; five wrong
     * tries (or an expired step) end the step: the user starts again with the password.
     *
     * @return ?array{user: User, remember: bool}
     */
    public static function verify(string $code): ?array
    {
        $step = session(self::SESSION_KEY);
        $user = self::user();
        if ($user === null) {
            self::forget();

            return null;
        }

        $step['tries']++;
        $right = $step['hash'] !== '' && hash_equals($step['hash'], hash('sha256', $step['salt'].preg_replace('/\D/', '', $code)));
        if ($right) {
            self::forget();

            return ['user' => $user, 'remember' => (bool) $step['remember']];
        }
        if ($step['tries'] >= self::MAX_TRIES) {
            self::forget();

            return null;
        }
        session()->put(self::SESSION_KEY, $step);

        return null;
    }

    public static function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    private static function send(User $user): void
    {
        $step = session(self::SESSION_KEY);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $step['salt'] = bin2hex(random_bytes(8));
        $step['hash'] = hash('sha256', $step['salt'].$code);
        $step['sends']++;
        $step['sentAt'] = now()->getTimestamp();
        $step['tries'] = 0;
        session()->put(self::SESSION_KEY, $step);

        Mail::to($user->email)->locale($user->preferredLocale() ?? app()->getLocale())->send(new LoginCodeMail($code, (int) floor(self::LIFETIME_SECONDS / 60)));
    }
}
