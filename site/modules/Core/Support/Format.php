<?php

namespace Modules\Core\Support;

use Illuminate\Support\Carbon;

/** Display helpers shared by every module. */
final class Format
{
    /** Every date and time shown by the application is in this zone, whatever the server's clock says (the engine plans its schedules in it too). */
    public const TIMEZONE = 'Europe/Paris';

    public static function date(Carbon|string|null $date, string $format = 'j F Y'): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return Carbon::parse($date)->setTimezone(self::TIMEZONE)->locale(app()->getLocale())->translatedFormat($format);
    }

    /** The short numeric date every page uses: 31/12/2026, or 12/31/2026 in English. */
    public static function shortDate(Carbon|string|null $date): string
    {
        return self::date($date, app()->getLocale() === 'en' ? 'm/d/Y' : 'd/m/Y');
    }

    /** The short date and the time: 31/12/2026 14:05. */
    public static function dateTime(Carbon|string|null $date): string
    {
        return self::date($date, (app()->getLocale() === 'en' ? 'm/d/Y' : 'd/m/Y').' H:i');
    }

    /** The day and month only (31/12, 12/31 in English), for the axis of a chart whose year is said elsewhere. */
    public static function shortDay(Carbon|string|null $date): string
    {
        return self::date($date, app()->getLocale() === 'en' ? 'm/d' : 'd/m');
    }

    /** A moment given by the engine (milliseconds since 1970), in the display zone. */
    public static function moment(int|float $milliseconds): Carbon
    {
        return Carbon::createFromTimestampMs($milliseconds, self::TIMEZONE);
    }

    /** A moment given in seconds since 1970 (a heartbeat, a status file), in the display zone. */
    public static function at(int|float $seconds): Carbon
    {
        return Carbon::createFromTimestamp($seconds, self::TIMEZONE);
    }

    /** Initials of a display name, for avatars without a photo. */
    public static function initials(string $name): string
    {
        $parts = preg_split('/[\s\-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice($parts, 0, 2));

        return implode('', $letters) ?: '?';
    }
}
