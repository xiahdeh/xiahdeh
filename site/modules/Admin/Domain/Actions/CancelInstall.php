<?php

namespace Modules\Admin\Domain\Actions;

use Modules\Accounts\Domain\Models\User;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Core\Events\AdminActionPerformed;

/** Withdraws a request that the cron has not picked up yet (once it is under way it can only finish or be rolled back). */
final class CancelInstall
{
    public function __construct(private readonly UpdateState $state) {}

    /** @throws UpdateRefused */
    public function __invoke(User $admin): void
    {
        if ($this->state->status() !== UpdateState::QUEUED) {
            throw new UpdateRefused(__('Nothing is waiting: the installation has already started or ended.'));
        }
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::IDLE, 'command' => null, 'target' => null, 'auto' => false]);
        $this->state->log("Request cancelled by {$admin->email}.");
        AdminActionPerformed::dispatch($admin, 'system.update_cancelled');
    }
}
