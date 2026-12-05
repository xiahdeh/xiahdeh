<?php

namespace Modules\Core\Support;

use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Core\Models\Setting;
use Throwable;

/**
 * Typed access to editable settings. One cached read of the whole table per
 * request lifetime/cache TTL; writes invalidate it. A missing table (fresh
 * install before migrate) never breaks the app: defaults are returned.
 */
final class Settings
{
    private const CACHE_KEY = 'core.settings';

    /** @var ?array<string, mixed> */
    private ?array $loaded = null;

    public function __construct(private readonly Cache $cache) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        $this->forget();
    }

    public function forget(): void
    {
        $this->loaded = null;
        $this->cache->forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            return $this->loaded = $this->cache->remember(
                self::CACHE_KEY,
                3600,
                fn () => Setting::query()->pluck('value', 'key')->all(),
            );
        } catch (Throwable) {
            return $this->loaded = [];
        }
    }
}
