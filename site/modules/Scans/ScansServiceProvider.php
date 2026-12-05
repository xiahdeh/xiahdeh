<?php

namespace Modules\Scans;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Accounts\Events\UserDeleting;
use Modules\Core\Module\ModuleServiceProvider;
use Modules\Core\Support\Nav;
use Modules\Core\Support\NotificationCategories;
use Modules\Core\Support\PersonalData;
use Modules\Core\Support\Tabs;
use Modules\Scans\Domain\Listeners\PurgeUserAnalyses;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\ScansPersonalData;
use Modules\Scans\Http\Livewire\NewScan;
use Modules\Scans\Http\Livewire\ReportSettingsPage;
use Modules\Scans\Http\Livewire\ScanCompare;
use Modules\Scans\Http\Livewire\ScanList;
use Modules\Scans\Http\Livewire\ScanShow;
use Modules\Scans\Http\Livewire\ScheduleList;
use Modules\Scans\Http\Livewire\VisitorScanShow;

/** Starts scans on the engine (the Node API) and shows their progress and results. Stores nothing: the engine is the source of truth. */
class ScansServiceProvider extends ModuleServiceProvider
{
    public static function slug(): string
    {
        return 'scans';
    }

    public static function dependencies(): array
    {
        return ['accounts', 'notifications'];
    }

    protected function registerModule(): void
    {
        $this->app->singleton(Engine::class, fn () => new Engine(
            (string) config('xiahdeh.engine.url'),
            config('xiahdeh.engine.key'),
            (int) config('xiahdeh.engine.timeout'),
        ));
    }

    protected function bootModule(): void
    {
        Blade::anonymousComponentPath($this->modulePath('resources/views/components'), 'scans');

        foreach ([
            'scans.new-scan' => NewScan::class,
            'scans.list' => ScanList::class,
            'scans.show' => ScanShow::class,
            'scans.compare' => ScanCompare::class,
            'scans.schedules' => ScheduleList::class,
            'scans.report-settings' => ReportSettingsPage::class,
            'scans.visitor-show' => VisitorScanShow::class,
        ] as $name => $class) {
            Livewire::component($name, $class);
        }

        $this->app->make(Tabs::class)->add('settings', 'Reports', 'scans.settings', priority: 20, when: fn () => Gate::allows('administer'), module: 'scans');

        Event::listen(UserDeleting::class, PurgeUserAnalyses::class);
        $this->app->make(PersonalData::class)->add('scans', exporter: [ScansPersonalData::class, 'export']);

        $this->app->make(NotificationCategories::class)->add('analysis_finished', 'Analyses', 'When an analysis you asked for, or one of your schedules, is finished: the entry in the bell, and the report sent to your own address.', 'scans');

        $nav = $this->app->make(Nav::class);
        foreach (['side', 'main', 'tabbar'] as $zone) {
            $nav->add($zone, 'New scan', 'scans.create', 'magnifying-glass', priority: 10, pattern: 'scans.create', module: 'scans');
            $nav->add($zone, 'All scans', 'scans.all', 'rectangle-stack', priority: 20, pattern: 'scans.all', when: fn () => Gate::allows('administer'), module: 'scans');
            $nav->add($zone, 'My scans', 'scans.index', 'clock', priority: 30, pattern: 'scans.index|scans.show|scans.compare', module: 'scans');
            $nav->add($zone, 'Schedules', 'schedules.index', 'calendar-days', priority: 40, pattern: 'schedules.*', module: 'scans');
        }
    }
}
