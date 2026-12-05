<?php

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Cloudflare Turnstile: the anti-robot check of public forms. The answer is verified on the server, never trusted from the browser. */
final class Turnstile
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const MAX_TOKEN_LENGTH = 2048;

    public static function siteKey(): ?string
    {
        return self::configured('site_key');
    }

    /** Both keys are needed: without them the check cannot run, and a form that depends on it stays closed. */
    public static function enabled(): bool
    {
        return self::siteKey() !== null && self::configured('secret') !== null;
    }

    /** True only when Cloudflare confirms that this visitor solved the challenge. Any doubt (no token, no answer) is a no. */
    public static function verify(?string $token, ?string $ip): bool
    {
        if (! self::enabled() || $token === null || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => self::configured('secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]));

            return $response->successful() && $response->json('success') === true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private static function configured(string $key): ?string
    {
        $value = config("xiahdeh.turnstile.{$key}");

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
