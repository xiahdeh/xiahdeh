<?php

namespace Modules\Admin\Domain\Actions;

use Modules\Accounts\Domain\Models\User;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Updates\ReleaseSignature;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Domain\Updates\UpdatePreflight;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Core\Events\AdminActionPerformed;

/**
 * Asks for the announced release to be installed. Nothing is installed here: the request is written down and the cron
 * does the work a minute later (no web time limit, and the new code runs the second step). Every guard of the
 * installer is checked once more now, so a refusal reaches the administrator at the click rather than at 3 a.m.
 * With no administrator (the nightly automatic mode) the same guards apply.
 */
final class QueueInstall
{
    public function __construct(
        private readonly UpdatePaths $paths,
        private readonly UpdateState $state,
        private readonly ReleaseSignature $signature,
        private readonly ReleaseInfo $release,
        private readonly UpdatePreflight $preflight,
    ) {}

    /** @throws UpdateRefused */
    public function __invoke(?User $admin): void
    {
        $state = $this->state->get();
        if ($this->state->busy()) {
            throw new UpdateRefused(__('An update is already under way.'));
        }
        $available = $state['available'];
        if (! is_array($available) || ! UpdatePaths::isValidId($available['id'] ?? null)) {
            throw new UpdateRefused(__('No update is announced.'));
        }
        $id = $available['id'];
        $current = $this->release->id();
        if ($current === null) {
            throw new UpdateRefused(__('This copy has no release.json: it is a development copy and never updates itself.'));
        }
        if (version_compare($id, $current, '<=')) {
            throw new UpdateRefused(__('This release is not newer than the installed one.'));
        }
        $zip = $this->paths->packagePath($id);
        $sig = $this->paths->signaturePath($id);
        if (! is_file($zip) || ! is_file($sig)) {
            throw new UpdateRefused(__('The package and its .sig file are not in storage/app/updates/incoming.'));
        }
        $vouched = $this->signature->verify($zip, (string) file_get_contents($sig));
        if ($vouched === null || $vouched['id'] !== $id) {
            throw new UpdateRefused(__('The package does not match its signature: it will not be installed.'));
        }
        if (($blocking = $this->preflight->blocking()) !== null) {
            throw new UpdateRefused($blocking->label.': '.$blocking->detail);
        }

        $this->state->change(fn (array $s) => [...$s,
            'status' => UpdateState::QUEUED, 'command' => 'install', 'target' => ['id' => $id, 'type' => $vouched['type']],
            'requested_by' => $admin?->email, 'requested_at' => time(), 'auto' => $admin === null, 'error' => null, 'finished_at' => null,
        ]);
        $this->state->log($admin === null ? "Automatic installation of {$id} requested." : "Installation of {$id} requested by {$admin->email}.");
        if ($admin !== null) {
            AdminActionPerformed::dispatch($admin, 'system.update_queued', null, null, $id, ['type' => $vouched['type'], 'from' => $current]);
        }
    }
}
