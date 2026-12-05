<?php

namespace Modules\Admin\Domain\Updates;

/**
 * The last answer of {@see PackageMonitor} and the list of advisories the administrators were already told about, in a
 * file (not the cache: "clear the caches" and a cache driver change must not make the same advisory be announced again).
 */
final class PackageReport
{
    public function __construct(private readonly UpdatePaths $paths) {}

    /**
     * @return array{checked_at?: int, packages?: array<string, array<string, mixed>>, advisories?: list<array<string, mixed>>, announced?: list<string>}
     */
    public function get(): array
    {
        $raw = is_file($this->paths->packagesFile()) ? json_decode((string) @file_get_contents($this->paths->packagesFile()), true) : null;

        return is_array($raw) ? $raw : [];
    }

    /** @param array<string, mixed> $report */
    public function put(array $report): void
    {
        $this->paths->ensure();
        file_put_contents($this->paths->packagesFile(), (string) json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public function exists(): bool
    {
        return isset($this->get()['checked_at']);
    }
}
