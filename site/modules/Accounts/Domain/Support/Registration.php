<?php

namespace Modules\Accounts\Domain\Support;

use Modules\Core\Support\Settings;

/** Are visitors allowed to ask for an account? Closed by default: an administrator opens it, and every account then waits for approval. */
final class Registration
{
    public const SETTING = 'accounts.registration_open';

    public static function isOpen(): bool
    {
        return (bool) app(Settings::class)->get(self::SETTING, false);
    }

    public static function set(bool $open): void
    {
        app(Settings::class)->set(self::SETTING, $open);
    }
}
