<?php

namespace Modules\Scans\Domain\Support;

use Modules\Core\Support\Settings;

/** What the reports say about the person who sends them: where to book a call (the banner at the end of a report). */
final class ReportSettings
{
    public const BOOKING_URL = 'scans.booking_url';

    /** The page where a reader books an appointment; an administrator sets it in the settings, the site's contact page is the fallback. */
    public static function bookingUrl(): string
    {
        $url = (string) app(Settings::class)->get(self::BOOKING_URL, '');

        return self::isValidUrl($url) ? $url : (string) config('xiahdeh.booking_url');
    }

    /** An https address with no credentials: it ends up in a link of a page and of an e-mail. */
    public static function isValidUrl(string $url): bool
    {
        $parts = parse_url($url);

        return $parts !== false && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '' && ! isset($parts['user']) && ! isset($parts['pass'])
            && filter_var($url, FILTER_VALIDATE_URL) !== false && strlen($url) <= 2048;
    }
}
