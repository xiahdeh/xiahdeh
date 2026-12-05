<?php

namespace Modules\Admin\Http\Livewire;

use Livewire\Component;
use Modules\Admin\Domain\Actions\CancelInstall;
use Modules\Admin\Domain\Actions\ChangeUpdateSettings;
use Modules\Admin\Domain\Actions\CheckForUpdate;
use Modules\Admin\Domain\Actions\QueueInstall;
use Modules\Admin\Domain\Actions\QueueRollback;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Updates\ReleaseFeed;
use Modules\Admin\Domain\Updates\UpdatePreflight;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateSettings;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Core\Support\Concerns\ForAdministrators;
use Modules\Core\Support\Version;

/**
 * The release part of Administration > System: the installed version against the release waiting, the safe way to
 * install it (signed package, done by the cron, put back if anything fails), the automatic mode and the log of the last
 * update. The packages and their security advisories are in the Ecosystem folds of the same page.
 */
class UpdatesPage extends Component
{
    use ForAdministrators;

    /** off | patch | all: the automatic mode, saved at once when changed. */
    public string $mode = UpdateSettings::OFF;

    public function mount(UpdateSettings $settings): void
    {
        $this->administratorsOnly();
        $this->mode = $settings->mode();
    }

    public function updatedMode(): void
    {
        $this->administratorsOnly();
        $this->attempt(function (): void {
            app(ChangeUpdateSettings::class)(auth()->user(), $this->mode);
            $this->toast(__('Saved.'), 'success');
        });
        $this->mode = app(UpdateSettings::class)->mode();
    }

    public function checkNow(CheckForUpdate $check, ReleaseFeed $feed): void
    {
        $this->administratorsOnly();
        $found = $check(true);
        $error = $feed->enabled() ? ($feed->status()['error'] ?? null) : null;
        if (! $found && $error !== null) {
            $this->toast(__('The release server could not be asked: :reason', ['reason' => $error]), 'error');

            return;
        }
        $this->toast($found ? __('A new release is ready to install.') : __('No new release found.'), $found ? 'success' : 'warning');
    }

    public function install(QueueInstall $queue): void
    {
        $this->administratorsOnly();
        $this->attempt(function () use ($queue): void {
            $queue(auth()->user());
            $this->toast(__('Installation started. The page reloads when it is over.'), 'success');
            $this->dispatch('update-advance');   // the page does the steps right now (01-updates.js); the scheduler would do them anyway
        });
    }

    public function cancel(CancelInstall $cancel): void
    {
        $this->administratorsOnly();
        $this->attempt(function () use ($cancel): void {
            $cancel(auth()->user());
            $this->toast(__('Request cancelled.'), 'success');
        });
    }

    public function rollback(QueueRollback $rollback): void
    {
        $this->administratorsOnly();
        $this->attempt(function () use ($rollback): void {
            $rollback(auth()->user());
            $this->toast(__('Going back has been requested. It starts within a minute.'), 'success');
        });
    }

    public function render(UpdateState $states, ReleaseInfo $release, UpdatePreflight $preflight, QueueRollback $rollback, ReleaseFeed $feed)
    {
        $this->administratorsOnly();
        $state = $states->get();
        $build = $release->build();
        $available = $state['available'];
        // Only a release newer than the installed one is "available" (the one just installed stays in the folder).
        if (is_array($available) && $build && $build['id'] !== null && version_compare((string) $available['id'], $build['id'], '<=')) {
            $available = null;
        }

        // The release source (GitHub): when it was last asked, and whether it has been silent for too long (nobody could hide an update by blocking it).
        $source = $feed->enabled() ? ['repo' => $feed->repo(), 'status' => $feed->status()] : null;
        $silent = $source !== null && (($source['status']['last_ok_at'] ?? null) === null || time() - $source['status']['last_ok_at'] > 3 * 86400);

        return view('admin::livewire.updates', [
            'source' => $source,
            'silent' => $silent,
            'state' => $state,
            'build' => $build,
            'version' => Version::current(),
            'available' => $available,
            'blocking' => $preflight->blocking(),
            'running' => $states->busy(),
            'rollbackTarget' => $rollback->target(),
            'log' => array_reverse(array_slice($state['log'], -30)),
        ]);
    }

    /** @param callable(): void $callback */
    private function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (UpdateRefused $e) {
            $this->toast($e->getMessage(), 'error');
        }
    }

    private function toast(string $message, string $type): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }
}
