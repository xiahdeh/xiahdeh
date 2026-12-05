<?php

namespace Modules\Notifications;

use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;
use Modules\Core\Module\ModuleServiceProvider;
use Modules\Core\Support\Nav;
use Modules\Core\Support\PersonalData;
use Modules\Core\Support\Slots;
use Modules\Core\Support\Tabs;
use Modules\Notifications\Console\PruneNotifications;
use Modules\Notifications\Domain\Support\NotificationsPersonalData;
use Modules\Notifications\Http\Livewire\Bell;
use Modules\Notifications\Http\Livewire\NotificationList;
use Modules\Notifications\Http\Livewire\Preferences;
use Modules\Notifications\Http\Livewire\UnreadCount;

/**
 * The bell and the notification centre: in-app notifications (Laravel database channel) and the user's preferences per
 * category (Settings > Notifications). Other modules only declare categories and write Notification classes with the
 * RespectsPreferences trait; they never import this module.
 */
class NotificationsServiceProvider extends ModuleServiceProvider
{
    public static function slug(): string
    {
        return 'notifications';
    }

    public static function dependencies(): array
    {
        return ['accounts'];
    }

    protected function bootModule(): void
    {
        Livewire::component('notifications.bell', Bell::class);
        Livewire::component('notifications.list', NotificationList::class);
        Livewire::component('notifications.preferences', Preferences::class);
        Livewire::component('notifications.unread-count', UnreadCount::class);

        $this->app->make(Slots::class)->add('topbar.actions', 'livewire:notifications.bell', priority: 20, module: 'notifications');
        $this->app->make(Nav::class)->add('side', 'Notifications', 'notifications.index', 'bell', priority: 60, pattern: 'notifications.index', module: 'notifications', badge: 'notifications.unread-count');
        $this->app->make(Tabs::class)->add('settings', 'Notifications', 'notifications.preferences', priority: 20, module: 'notifications');

        $this->commands([PruneNotifications::class]);
        $this->app->booted(fn () => $this->app->make(Schedule::class)->command('notifications:prune')->dailyAt('03:30')->onOneServer());

        $this->app->make(PersonalData::class)->add('notifications', exporter: [NotificationsPersonalData::class, 'export'], eraser: [NotificationsPersonalData::class, 'erase'], priority: 40);
    }
}
