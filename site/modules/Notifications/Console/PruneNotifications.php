<?php

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/** Nightly clean-up: read notifications after 30 days, anything after 90 days (see config/xiahdeh.php). */
class PruneNotifications extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete old notifications (read ones first, then any)';

    public function handle(): int
    {
        $read = max(1, (int) config('xiahdeh.notifications.keep_read_days', 30));
        $any = max($read, (int) config('xiahdeh.notifications.keep_days', 90));

        $count = DatabaseNotification::query()->whereNotNull('read_at')->where('created_at', '<', now()->subDays($read))->delete()
            + DatabaseNotification::query()->where('created_at', '<', now()->subDays($any))->delete();

        $this->components->info(trans_choice(':count notification deleted.|:count notifications deleted.', $count));

        return self::SUCCESS;
    }
}
