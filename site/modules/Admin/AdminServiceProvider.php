<?php

namespace Modules\Admin;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Accounts\Events\UserDeleted;
use Modules\Admin\Console\CheckUpdates;
use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Console\RunUpdates;
use Modules\Admin\Domain\Listeners\ForgetDeletedUser;
use Modules\Admin\Domain\Listeners\RecordAdminAction;
use Modules\Admin\Domain\Updates\Installer;
use Modules\Admin\Domain\Updates\LaravelSiteOperations;
use Modules\Admin\Domain\Updates\ReleaseSignature;
use Modules\Admin\Domain\Updates\SiteOperations;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Admin\Http\Livewire\EcosystemPanel;
use Modules\Admin\Http\Livewire\JournalPage;
use Modules\Admin\Http\Livewire\SystemPage;
use Modules\Admin\Http\Livewire\UpdatesPage;
use Modules\Core\Events\AdminActionPerformed;
use Modules\Core\Module\ModuleServiceProvider;
use Modules\Core\Support\NotificationCategories;
use Modules\Core\Support\Tabs;

/**
 * The Administration (the pages themselves are tabs the other modules contribute): who may open it is decided by the
 * role alone (administrator or moderator, see the Gates administer and moderate); this module keeps the journal of
 * sensitive actions, the System page and the update system (docs/UPGRADING.md).
 */
class AdminServiceProvider extends ModuleServiceProvider
{
    public static function slug(): string
    {
        return 'admin';
    }

    public static function dependencies(): array
    {
        return ['accounts'];
    }

    protected function registerModule(): void
    {
        // Fail closed: without config/release-public-key.pem no package verifies, so none is installed.
        $this->app->singleton(ReleaseSignature::class, fn () => ReleaseSignature::fromFile(base_path('config/release-public-key.pem')));
        $this->app->singleton(UpdatePaths::class, fn () => new UpdatePaths);
        $this->app->bind(SiteOperations::class, LaravelSiteOperations::class);
        $this->app->bind(Installer::class, fn ($app) => new Installer($app->make(UpdatePaths::class), $app->make(UpdateState::class), $app->make(SiteOperations::class), $app->make(ReleaseSignature::class), base_path()));
    }

    protected function bootModule(): void
    {
        Livewire::component('admin.journal', JournalPage::class);
        Livewire::component('admin.system', SystemPage::class);
        Livewire::component('admin.updates', UpdatesPage::class);
        Livewire::component('admin.ecosystem', EcosystemPanel::class);

        // System and Journal come before every other tab.
        $tabs = $this->app->make(Tabs::class);
        $tabs->add('admin', 'System', 'admin.system', priority: 1, when: fn () => Gate::allows('administer'), module: 'admin');
        $tabs->add('admin', 'Journal', 'admin.journal', priority: 95, when: fn () => Gate::allows('administer'), module: 'admin');

        // System news for the administrators only, chosen per channel in the account's notification settings.
        $categories = $this->app->make(NotificationCategories::class);
        $categories->add('system_security', 'Security advisories', 'When a security advisory applies to a package this site runs.', 'admin', admin: true);
        $categories->add('system_updates', 'Updates', 'How an update ended: installed, put back or failed.', 'admin', admin: true);

        Event::listen(AdminActionPerformed::class, RecordAdminAction::class);
        Event::listen(UserDeleted::class, ForgetDeletedUser::class);

        $this->commands([Heartbeat::class, CheckUpdates::class, RunUpdates::class]);
        // The heartbeat proves the scheduler runs; the update check looks in the incoming folder and at the releases at EVERY
        // pass (a release dropped by FTP is seen, and installed when the automatic mode allows it); the update runner then does
        // the next step of a queued installation, in the same pass (no overlap protection on purpose: the installer has its own file lock).
        $this->app->booted(function (): void {
            $schedule = $this->app->make(Schedule::class);
            // The heartbeat and the runner also run while the site is in maintenance: an update puts it there between its two steps.
            $schedule->command('xiahdeh:heartbeat')->everyMinute()->evenInMaintenanceMode();
            $schedule->command('xiahdeh:updates:check')->everyMinute()->onOneServer();   // BEFORE the runner: what it queues starts in this very pass
            $schedule->command('xiahdeh:updates:run')->everyMinute()->evenInMaintenanceMode();
        });
    }
}
