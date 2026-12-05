<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Modules\Admin\Domain\Updates\Installer;

/**
 * Scheduled every minute: does the next step of an update waiting in the queue (see {@see Installer}). It is the cron
 * that installs, not the web page, so there is no web time limit and the second step already runs the new code.
 */
class RunUpdates extends Command
{
    protected $signature = 'xiahdeh:updates:run';

    protected $description = 'Carry out the next step of a queued update (installation or rollback)';

    public function handle(Installer $installer): int
    {
        $step = $installer->tick();
        if ($step === null) {
            return self::SUCCESS;
        }
        $this->line("Update step done: {$step}.");

        // The files of the site were just replaced while this process keeps running: stop here, so nothing else of this
        // minute's schedule loads a mix of old and new classes. Everything else is repeated the next minute anyway.
        if ($step === 'applied' && ! app()->runningUnitTests()) {
            exit(self::SUCCESS);
        }

        return $step === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
