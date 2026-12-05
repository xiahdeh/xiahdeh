<?php

namespace Modules\Core\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A limit on repeated attempts (password checks, look-ups by e-mail...), answered as a form error on one field.
 * Every call counts as an attempt; `clear()` forgets them once the attempt succeeded.
 */
final class Attempts
{
    public static function limit(string $key, int $max, int $decaySeconds, string $field): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([
                $field => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
        RateLimiter::hit($key, $decaySeconds);
    }

    /** The password of a signed-in person asked again before a sensitive action: one shared counter for all of them, 5 tries per 10 minutes. */
    public static function checkPassword(Authenticatable $user, string $password, string $field): void
    {
        $key = 'password-check:'.$user->getAuthIdentifier();
        self::limit($key, 5, 600, $field);
        if (! Hash::check($password, (string) $user->getAuthPassword())) {
            throw ValidationException::withMessages([$field => __('The password is incorrect.')]);
        }
        self::clear($key);
    }

    public static function clear(string $key): void
    {
        RateLimiter::clear($key);
    }
}
