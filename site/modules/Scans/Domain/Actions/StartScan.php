<?php

namespace Modules\Scans\Domain\Actions;

use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ScanAccess;

/** Asks the engine to scan addresses typed by a signed-in user, tagged with that user. The engine re-validates them (public host, SSRF guards). */
final class StartScan
{
    /** Addresses of one list: a member's limit, and an administrator's (the engine refuses more than 500 in one request). */
    public const MAX_BULK_MEMBER = 10;

    public const MAX_BULK_ADMIN = 500;

    public function __construct(private readonly Engine $engine) {}

    /**
     * @param  list<string>  $recipients  who gets the report by e-mail when it is done (already checked by the caller)
     * @return string the id of the queued scan
     *
     * @throws EngineException
     */
    public function __invoke(string $address, array $recipients = [], ?string $locale = null): string
    {
        $scan = $this->engine->createScan(
            self::normalize($address),
            $locale ?? (app()->getLocale() === 'en' ? 'en' : 'fr'),
            ScanAccess::owner(),
            $recipients,
        );

        return $scan['id'];
    }

    /**
     * Many addresses (one per line, any separator) at once, the first $max of them.
     *
     * @param  list<string>  $recipients  who gets the report of each one by e-mail (already checked by the caller)
     * @return array{accepted: int, rejected: list<string>} the addresses the engine refused
     *
     * @throws EngineException
     */
    public function bulk(string $text, int $max = self::MAX_BULK_MEMBER, array $recipients = []): array
    {
        $urls = [];
        $rejected = [];
        foreach (preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $url = self::normalize($line);
            if (self::acceptable($url)) {
                $urls[$url] = $url;
            } else {
                $rejected[] = mb_substr($line, 0, 80);
            }
        }
        if ($urls === []) {
            return ['accepted' => 0, 'rejected' => $rejected];
        }

        $result = $this->engine->createBulk(array_slice(array_values($urls), 0, $max), ScanAccess::owner(), $recipients);

        return [
            'accepted' => count($result['accepted']),
            'rejected' => [...$rejected, ...array_map(fn (array $r) => mb_substr((string) $r['url'], 0, 80), $result['rejected'])],
        ];
    }

    /** "example.com" => "https://example.com": people rarely type the scheme. */
    public static function normalize(string $address): string
    {
        $address = trim($address);

        return preg_match('#^[a-z][a-z0-9+.\-]*://#i', $address) === 1 ? $address : 'https://'.$address;
    }

    /** A normalised address the engine may be asked about: a well-formed http(s) URL (the engine then checks the host itself). */
    public static function acceptable(string $normalized): bool
    {
        return filter_var($normalized, FILTER_VALIDATE_URL) !== false && in_array(parse_url($normalized, PHP_URL_SCHEME), ['http', 'https'], true);
    }
}
