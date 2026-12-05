<?php

namespace Modules\Core\Module;

use Throwable;

/**
 * Knows which modules are loaded, which failed and why. Read by the admin
 * "system" page, the `xiahdeh:modules` command and the health check.
 */
final class ModuleRegistry
{
    public const LOADED = 'loaded';

    public const DISABLED = 'disabled';

    public const FAILED = 'failed';

    /** @var array<string, array{provider: class-string, status: string, error: ?string, path: ?string}> */
    private array $modules = [];

    /** @param class-string<ModuleServiceProvider> $provider */
    public function declare(string $slug, string $provider): void
    {
        $this->modules[$slug] = [
            'provider' => $provider,
            'status' => self::LOADED,
            'error' => null,
            'path' => null,
        ];
    }

    public function disable(string $slug, string $reason): void
    {
        $this->setStatus($slug, self::DISABLED, $reason);
    }

    public function fail(string $slug, Throwable|string $reason): void
    {
        $this->setStatus($slug, self::FAILED, $reason instanceof Throwable ? $reason::class.': '.$reason->getMessage() : $reason);
    }

    public function setPath(string $slug, string $path): void
    {
        if (isset($this->modules[$slug])) {
            $this->modules[$slug]['path'] = $path;
        }
    }

    public function isLoaded(string $slug): bool
    {
        return ($this->modules[$slug]['status'] ?? null) === self::LOADED;
    }

    /** @return array<string, array{provider: class-string, status: string, error: ?string, path: ?string}> */
    public function all(): array
    {
        return $this->modules;
    }

    /** @return list<string> slugs of the modules that are up */
    public function loaded(): array
    {
        return array_keys(array_filter($this->modules, fn (array $m) => $m['status'] === self::LOADED));
    }

    public function pathOf(string $slug): ?string
    {
        return $this->modules[$slug]['path'] ?? null;
    }

    private function setStatus(string $slug, string $status, string $error): void
    {
        if (isset($this->modules[$slug])) {
            $this->modules[$slug]['status'] = $status;
            $this->modules[$slug]['error'] = $error;
        }
    }
}
