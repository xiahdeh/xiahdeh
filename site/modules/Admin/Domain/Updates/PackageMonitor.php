<?php

namespace Modules\Admin\Domain\Updates;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Compares the packages this installation runs with the public registry (Packagist): which direct packages have a newer
 * version, and which installed versions (direct or not) have a published security advisory: the same source
 * `composer audit` uses, but asked live, so a flaw published after the release was built is still reported.
 *
 * Only package NAMES and the registry's public data travel; nothing about the site, its members or its address, and
 * the client name is generic. Read-only: it informs, it never installs a package.
 */
final class PackageMonitor
{
    private const REGISTRY = 'https://repo.packagist.org/p2/';

    private const ADVISORIES = 'https://packagist.org/api/security-advisories/';

    /**
     * What is installed (production packages only: development tools are not on the server).
     *
     * @return array<string, array{version: string, direct: bool, constraint: ?string}>
     */
    public function inventory(): array
    {
        $direct = $this->directRequirements();
        $root = InstalledVersions::getRootPackage()['name'];
        $packages = [];
        foreach (InstalledVersions::getInstalledPackages() as $name) {
            $version = InstalledVersions::getPrettyVersion($name);
            if ($name === $root || $version === null || str_starts_with($version, 'dev-') || ! InstalledVersions::isInstalled($name, false)) {
                continue;
            }
            $packages[$name] = ['version' => ltrim($version, 'v'), 'direct' => isset($direct[$name]), 'constraint' => $direct[$name] ?? null];
        }
        ksort($packages);

        return $packages;
    }

    /**
     * @return ?array{checked_at: int, packages: array<string, array{installed: string, direct: bool, latest: ?string, compatible: ?string}>, advisories: list<array{id: string, package: string, installed: string, title: string, cve: ?string, link: ?string}>}
     *                                                                                                                                                                                                                                                             null when the registry could not be reached (the previous answer then stays)
     */
    public function check(): ?array
    {
        $inventory = $this->inventory();
        try {
            $advisories = $this->advisories($inventory);
            $packages = [];
            foreach ($inventory as $name => $package) {
                $latest = $package['direct'] ? $this->latest($name, $package['constraint']) : ['latest' => null, 'compatible' => null];
                $packages[$name] = ['installed' => $package['version'], 'direct' => $package['direct']] + $latest;
            }
        } catch (Throwable) {
            return null;
        }

        return ['checked_at' => time(), 'packages' => $packages, 'advisories' => $advisories];
    }

    /**
     * @param  array<string, array{version: string, direct: bool, constraint: ?string}>  $inventory
     * @return list<array{id: string, package: string, installed: string, title: string, cve: ?string, link: ?string}>
     */
    private function advisories(array $inventory): array
    {
        $found = [];
        foreach (array_chunk(array_keys($inventory), 80) as $names) {
            $response = $this->http()->asForm()->post(self::ADVISORIES, ['packages' => $names])->throw()->json();
            foreach ((array) ($response['advisories'] ?? []) as $name => $list) {
                foreach ((array) $list as $advisory) {
                    if (! isset($inventory[$name]) || ! is_array($advisory) || ! $this->affects($inventory[$name]['version'], (string) ($advisory['affectedVersions'] ?? ''))) {
                        continue;
                    }
                    $link = $advisory['link'] ?? null;
                    $id = mb_substr((string) ($advisory['advisoryId'] ?? $advisory['remoteId'] ?? md5($name.($advisory['title'] ?? ''))), 0, 80);
                    $found[$name.'|'.$id] = [
                        'id' => $id,
                        'package' => $name,
                        'installed' => $inventory[$name]['version'],
                        'title' => mb_substr((string) ($advisory['title'] ?? ''), 0, 200),
                        'cve' => is_string($advisory['cve'] ?? null) ? $advisory['cve'] : null,
                        'link' => is_string($link) && str_starts_with($link, 'https://') ? $link : null,
                    ];
                }
            }
        }

        return array_values($found); // one line per package and advisory, whatever the number of requests
    }

    private function affects(string $version, string $affected): bool
    {
        if ($affected === '') {
            return false;
        }
        try {
            return Semver::satisfies($version, $affected);
        } catch (Throwable) {
            return false; // a range we cannot read is not reported as a certainty
        }
    }

    /**
     * @return array{latest: ?string, compatible: ?string} newest stable version overall, and newest the constraint allows
     */
    private function latest(string $name, ?string $constraint): array
    {
        $data = $this->http()->get(self::REGISTRY.$name.'.json')->throw()->json();
        $versions = [];
        foreach ((array) ($data['packages'][$name] ?? []) as $entry) {
            $version = is_array($entry) ? ($entry['version'] ?? null) : null;
            try {
                if (is_string($version) && VersionParser::parseStability($version) === 'stable') {
                    $versions[] = ltrim($version, 'v');
                }
            } catch (Throwable) {
                // not a version we understand: ignored
            }
        }
        if ($versions === []) {
            return ['latest' => null, 'compatible' => null];
        }
        $sorted = Semver::rsort($versions);
        $compatible = null;
        if ($constraint !== null) {
            try {
                $allowed = array_values(array_filter($sorted, fn (string $v) => Semver::satisfies($v, $constraint)));
                $compatible = $allowed[0] ?? null;
            } catch (Throwable) {
                $compatible = null;
            }
        }

        return ['latest' => $sorted[0], 'compatible' => $compatible];
    }

    /** @return array<string, string> package => constraint, from composer.json (platform requirements left out) */
    private function directRequirements(): array
    {
        $file = base_path('composer.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $require = is_array($data) ? (array) ($data['require'] ?? []) : [];

        return array_filter($require, fn ($constraint, $name) => is_string($name) && is_string($constraint) && $name !== 'php' && ! str_starts_with($name, 'ext-') && ! str_starts_with($name, 'lib-'), ARRAY_FILTER_USE_BOTH);
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->retry(1, 500, throw: false)->withUserAgent('php-package-update-check/1.0')->acceptJson();
    }
}
