<?php

namespace Modules\Admin\Http\Livewire;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Admin\Domain\Actions\CheckForUpdate;
use Modules\Admin\Domain\Actions\CheckPackages;
use Modules\Admin\Domain\Support\Check;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Updates\PackageReport;
use Modules\Core\Support\Concerns\ForAdministrators;
use Modules\Core\Support\Format;
use Throwable;

/**
 * Administration > System > Ecosystem (the lower part of the Status card): what this site runs (our release, PHP, Laravel, the database) against the latest
 * versions, every package of the application against the public registry, and the known security advisories.
 *
 * The outside world is asked ONLY when this screen is opened (or "Refresh" is pressed): the registry and the release
 * address are never contacted by the scheduler or by any other page. An answer less than ten minutes old is reused.
 */
class EcosystemPanel extends Component
{
    use ForAdministrators;

    private const FRESH_SECONDS = 600;

    public bool $loaded = false;

    public bool $unreachable = false;

    public function mount(): void
    {
        $this->administratorsOnly();
    }

    /** Called by wire:init as soon as the panel is on screen: the page itself is not slowed down by the lookups. */
    public function load(CheckForUpdate $update, CheckPackages $packages, PackageReport $report): void
    {
        $this->administratorsOnly();
        $this->fetch($update, $packages, $report, false);
    }

    #[On('ecosystem-refresh')]
    public function refresh(CheckForUpdate $update, CheckPackages $packages, PackageReport $report): void
    {
        $this->administratorsOnly();
        $this->fetch($update, $packages, $report, true);
        $this->dispatch('toast', message: $this->unreachable ? __('The package registry could not be reached.') : __('Versions refreshed.'), type: $this->unreachable ? 'error' : 'success');
    }

    public function render(PackageReport $reports, ReleaseInfo $release)
    {
        $this->administratorsOnly();
        $report = $reports->get();
        $packages = (array) ($report['packages'] ?? []);

        return view('admin::livewire.ecosystem', [
            'site' => $this->site($packages, $release),
            'advisories' => $this->advisories($report),
            'packages' => $this->packages($packages),
            'indirect' => count(array_filter($packages, fn ($package) => ! ($package['direct'] ?? false))),
            'checkedAt' => isset($report['checked_at']) ? Format::at((int) $report['checked_at'])->format('d/m/Y H:i') : null,
        ]);
    }

    private function fetch(CheckForUpdate $update, CheckPackages $packages, PackageReport $report, bool $force): void
    {
        $update();   // the release source (at most every ten minutes) and the incoming folder
        $checked = (int) ($report->get()['checked_at'] ?? 0);
        if ($force || time() - $checked > self::FRESH_SECONDS) {
            $this->unreachable = ! $packages();
        }
        $this->loaded = true;
    }

    /**
     * @param  array<string, array<string, mixed>>  $packages
     * @return list<Check>
     */
    private function site(array $packages, ReleaseInfo $release): array
    {
        $build = $release->build();
        $id = $release->id();
        $lines = [];

        $built = $build && $build['built_at'] ? ' · '.__('built :date', ['date' => $this->date($build['built_at'])]) : '';
        // A release waiting to be installed is shown (with its Install button) in the release block at the top of the page.
        $lines[] = Check::info(__('This site (release)'), ($id ?? __('development copy')).$built);

        $lines[] = version_compare(PHP_VERSION, '8.4.0', '>=') ? Check::ok('PHP', PHP_VERSION) : Check::bad('PHP', __(':version: the application needs 8.4 or newer.', ['version' => PHP_VERSION]));

        foreach (['laravel/framework' => 'Laravel', 'livewire/livewire' => 'Livewire'] as $name => $label) {
            $lines[] = $this->versionLine($label, $name, $packages);
        }
        $lines[] = Check::info(__('Database'), $this->database());

        return $lines;
    }

    /** @param array<string, array<string, mixed>> $packages */
    private function versionLine(string $label, string $name, array $packages): Check
    {
        $package = $packages[$name] ?? null;
        if ($package === null) {
            return Check::info($label, $name === 'laravel/framework' ? app()->version() : '—');
        }

        return $this->packageLine($label, $package);
    }

    /**
     * @param  array<string, mixed>  $package
     */
    private function packageLine(string $label, array $package): Check
    {
        $installed = (string) $package['installed'];
        $compatible = $package['compatible'] ?? null;
        $latest = $package['latest'] ?? null;
        if ($compatible !== null && version_compare($compatible, $installed, '>')) {
            return Check::warn($label, __(':installed installed · :latest available within your version rules', ['installed' => $installed, 'latest' => $compatible]));
        }
        if ($latest !== null && version_compare($latest, $installed, '>')) {
            return Check::info($label, __(':installed installed · new major version :latest (a project to plan)', ['installed' => $installed, 'latest' => $latest]));
        }

        return $latest === null ? Check::info($label, $installed) : Check::ok($label, __(':installed (latest)', ['installed' => $installed]));
    }

    /**
     * @param  array<string, array<string, mixed>>  $packages
     * @return list<Check>
     */
    private function packages(array $packages): array
    {
        $lines = [];
        foreach ($packages as $name => $package) {
            if ($package['direct'] ?? false) {
                $lines[] = $this->packageLine((string) $name, $package);
            }
        }
        // What needs a move first.
        usort($lines, fn (Check $a, Check $b) => [$b->needsAttention(), $a->label] <=> [$a->needsAttention(), $b->label]);

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<Check>
     */
    private function advisories(array $report): array
    {
        $lines = [];
        foreach ((array) ($report['advisories'] ?? []) as $advisory) {
            $lines[] = Check::bad($advisory['package'].' '.$advisory['installed'], $advisory['title'].($advisory['cve'] ? ' ('.$advisory['cve'].')' : ''), $advisory['link']);
        }

        return $lines;
    }

    private function database(): string
    {
        try {
            $driver = (string) DB::connection()->getDriverName();
            $row = DB::selectOne($driver === 'sqlite' ? 'select sqlite_version() as v' : 'select version() as v');

            return ucfirst($driver === 'mariadb' ? 'MariaDB' : $driver).' '.($row->v ?? '');
        } catch (Throwable) {
            return __('The database does not answer.');
        }
    }

    private function date(?string $iso): string
    {
        try {
            return $iso === null ? '—' : Carbon::parse($iso)->format('d/m/Y');
        } catch (Throwable) {
            return '—';
        }
    }
}
