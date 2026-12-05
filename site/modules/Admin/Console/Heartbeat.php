<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled every minute: proves that the server's cron really runs `schedule:run` (Administration > System), and notes
 * which PHP the cron uses (it can differ from the website's PHP on shared hosting, and updates are installed by the cron).
 */
class Heartbeat extends Command
{
    public const CACHE_KEY = 'admin.system.heartbeat';

    protected $signature = 'xiahdeh:heartbeat';

    protected $description = 'Record that the scheduler is running';

    public function handle(): int
    {
        Cache::forever(self::CACHE_KEY, ['at' => now()->timestamp, 'php' => PHP_VERSION, 'memory' => (string) ini_get('memory_limit')]);

        return self::SUCCESS;
    }

    /** @return ?array{at: int, php: ?string, memory: ?string} the last heartbeat (an older single timestamp is still understood) */
    public static function last(): ?array
    {
        $value = Cache::get(self::CACHE_KEY);
        if (is_int($value)) {
            return ['at' => $value, 'php' => null, 'memory' => null];
        }

        return is_array($value) && isset($value['at']) ? ['at' => (int) $value['at'], 'php' => $value['php'] ?? null, 'memory' => $value['memory'] ?? null] : null;
    }
}
