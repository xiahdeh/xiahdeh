<?php

namespace Modules\Admin\Domain\Actions;

use Modules\Accounts\Domain\Models\User;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Domain\Updates\UpdatePreflight;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Core\Events\AdminActionPerformed;

/**
 * Asks to go back to the release that was installed before the last one (its backup is kept). Done by the cron like an
 * installation. The database keeps the migrations that ran: they follow the expand/contract rule, so the older code still works.
 */
final class QueueRollback
{
    public function __construct(
        private readonly UpdatePaths $paths,
        private readonly UpdateState $state,
        private readonly ReleaseInfo $release,
        private readonly UpdatePreflight $preflight,
    ) {}

    /** The release a rollback would return to, or null when there is no backup. */
    public function target(): ?string
    {
        $state = $this->state->get();
        $from = $state['from'];

        return in_array($state['status'], [UpdateState::DONE, UpdateState::ROLLED_BACK, UpdateState::FAILED], true) && is_string($from) && is_file($this->paths->backupPath($from)) && $this->release->id() !== $from ? $from : null;
    }

    /** @throws UpdateRefused */
    public function __invoke(User $admin): void
    {
        if ($this->state->busy()) {
            throw new UpdateRefused(__('An update is already under way.'));
        }
        $back = $this->target();
        if ($back === null) {
            throw new UpdateRefused(__('There is no previous release to go back to.'));
        }
        if (($blocking = $this->preflight->blocking()) !== null) {
            throw new UpdateRefused($blocking->label.': '.$blocking->detail);
        }

        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::QUEUED, 'command' => 'rollback', 'target' => ['id' => $back, 'type' => null], 'requested_by' => $admin->email, 'requested_at' => time(), 'auto' => false, 'error' => null, 'finished_at' => null]);
        $this->state->log("Going back to {$back} requested by {$admin->email}.");
        AdminActionPerformed::dispatch($admin, 'system.update_rollback_queued', null, null, $back);
    }
}
