<?php

namespace Modules\Admin\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Admin\Domain\Actions\ClearCaches;
use Modules\Admin\Domain\Actions\MigratePending;
use Modules\Admin\Domain\Actions\RetryFailedJobs;
use Modules\Admin\Domain\Actions\SendTestEmail;
use Modules\Admin\Domain\Actions\SetMaintenanceMode;
use Modules\Admin\Domain\Support\SystemStatus;
use Modules\Admin\Domain\Updates\UpdatePreflight;
use Modules\Core\Support\Concerns\ForAdministrators;

/**
 * Administration > System, in one card: the release (installed version, the release waiting, automatic mode: the
 * embedded `admin.updates` component), a few safe actions, and a fold per subject for how the installation is doing
 * (security, server, modules, services, self-update, versions, packages, known vulnerabilities). It never changes code
 * or dependencies: those are updated on the developer's computer, tested, and shipped as a signed ZIP (docs/UPGRADING.md).
 */
#[Layout('core::layouts.app')]
class SystemPage extends Component
{
    use ForAdministrators;

    public function mount(): void
    {
        $this->administratorsOnly();
    }

    public function toggleMaintenance(SetMaintenanceMode $maintenance): void
    {
        $this->administratorsOnly();
        $goingDown = ! app()->isDownForMaintenance();
        $maintenance(auth()->user(), $goingDown);   // the bypass cookie rides on this response: the administrator stays on this page
        $this->toast($goingDown ? __('The site is now in maintenance mode.') : __('The site is back online.'), 'success');
    }

    public function migrate(MigratePending $migrate): void
    {
        $this->administratorsOnly();
        $ran = $migrate(auth()->user());
        $this->toast($ran === 0 ? __('Nothing to migrate.') : trans_choice(':count migration ran.|:count migrations ran.', $ran), 'success');
    }

    public function clearCaches(ClearCaches $clear): void
    {
        $this->administratorsOnly();
        $rebuilt = $clear(auth()->user());
        $this->toast($rebuilt ? __('Caches refreshed.') : __('Caches emptied, but they could not be rebuilt: the site runs uncached, which is only slower.'), $rebuilt ? 'success' : 'warning');
    }

    public function retryJobs(RetryFailedJobs $retry): void
    {
        $this->administratorsOnly();
        $count = $retry(auth()->user());
        $this->toast($count === 0 ? __('No failed job.') : trans_choice(':count job put back in the queue.|:count jobs put back in the queue.', $count), 'success');
    }

    public function sendTestEmail(SendTestEmail $send): void
    {
        $this->administratorsOnly();
        $send(auth()->user());
        $this->toast(__('Test message sent to :email.', ['email' => auth()->user()->email]), 'success');
    }

    public function render(SystemStatus $status, UpdatePreflight $preflight)
    {
        $this->administratorsOnly();
        $sections = $status->sections();
        // The "can this server update itself?" test is one more fold of the same list.
        $sections[__('Self-update')] = $preflight->details();

        return view('admin::livewire.system', [
            'sections' => $sections,
            'down' => app()->isDownForMaintenance(),
            'bypassUrl' => $status->maintenanceBypassUrl(),
            'failedJobs' => $status->failedJobs(),
        ])->title(__('System'));
    }

    private function toast(string $message, string $type): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }
}
