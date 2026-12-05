<?php

namespace Modules\Core\Support;

/**
 * The interface languages. Source strings in the code are English (that is the "en" pack, no file needed);
 * every other language is one `resources/lang/<code>.json` per module (see docs/LANGUAGES.md).
 */
final class Locales
{
    /** @return array<string, string> code => name in its own language */
    public static function available(): array
    {
        return (array) config('xiahdeh.locales', ['en' => 'English']);
    }

    public static function supports(string $code): bool
    {
        return array_key_exists($code, self::available());
    }

    /** Languages that need a translation pack: everything but the English source. */
    public static function translated(): array
    {
        return array_values(array_diff(array_keys(self::available()), ['en']));
    }
}
