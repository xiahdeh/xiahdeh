<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Modules\Admin\Domain\Actions\CheckForUpdate;
use Modules\Admin\Domain\Actions\QueueInstall;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateSettings;
use Modules\Admin\Domain\Updates\UpdateState;

/**
 * Scheduled at every pass of the scheduler: looks for a newer signed release (the release repository, at most every ten
 * minutes, and the incoming folder where a package may also be dropped by FTP). When the
 * administrator chose automatic updates it also queues a verified release of an allowed type (the runner, next in the same
 * pass, starts it). A release the installer already tried and gave up (failed or rolled back) is not queued again by itself,
 * otherwise a broken release would put the site in maintenance at every pass; the administrator can still install it by hand.
 * Without the automatic choice it only informs. The packages and their security advisories are NOT looked up here: that happens only while the System screen
 * is open (see EcosystemPanel).
 */
class CheckUpdates extends Command
{
    protected $signature = 'xiahdeh:updates:check';

    protected $description = 'Look for a newer release (and install it when automatic updates are on)';

    public function handle(CheckForUpdate $check, UpdateSettings $settings, UpdateState $state, QueueInstall $queue): int
    {
        $this->line($check() ? 'A newer verified release is waiting to be installed.' : 'No newer verified release.');

        $current = $state->get();
        $available = $current['available'];
        $alreadyTried = in_array($current['status'], [UpdateState::FAILED, UpdateState::ROLLED_BACK], true)
            && is_array($available) && ($current['target']['id'] ?? null) === ($available['id'] ?? null);
        if (is_array($available) && ! $alreadyTried && $settings->allowsAutomatic((string) ($available['type'] ?? '')) && ! $state->busy()) {
            try {
                $queue(null);
                $this->line("Release {$available['id']} queued for installation.");
            } catch (UpdateRefused $e) {
                $state->log('Automatic update not done: '.$e->getMessage());
                $this->warn($e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
