<?php

namespace Modules\Admin\Domain\Updates;

use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Domain\Support\Check;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Core\Support\Format;

/**
 * "Can this server update itself?": every condition the installer relies on, checked from the page and again before an
 * update is queued. A line that is "bad" blocks the installation; the rest only informs.
 */
final class UpdatePreflight
{
    /** Folders the installer writes into (the rest of the site, .env and storage/ excepted, lives in them). */
    private const CODE_FOLDERS = ['app', 'bootstrap', 'config', 'database', 'modules', 'public', 'resources', 'routes', 'vendor'];

    public function __construct(
        private readonly UpdatePaths $paths,
        private readonly ReleaseInfo $release,
        private readonly ReleaseSignature $signature,
    ) {}

    /** @return list<Check> */
    public function checks(): array
    {
        $lines = [];
        $id = $this->release->id();
        $lines[] = $id !== null
            ? Check::ok(__('Installed release'), $id)
            : Check::bad(__('Installed release'), __('This copy has no release.json: it is a development copy and never updates itself.'));
        $lines[] = $this->signature->hasKey()
            ? Check::ok(__('Signature key'), __('Packages must be signed with your key (config/release-public-key.pem).'))
            : Check::bad(__('Signature key'), __('No public key (config/release-public-key.pem): no package can be verified, so none is installed.'));

        $missing = array_values(array_filter(['openssl', 'zip'], fn (string $extension) => ! extension_loaded($extension)));
        $lines[] = $missing === []
            ? Check::ok(__('PHP extensions'), 'openssl, zip')
            : Check::bad(__('PHP extensions'), __('Missing: :list', ['list' => implode(', ', $missing)]));

        $lines[] = $this->writable();
        $lines[] = $this->disk();
        array_push($lines, ...$this->cron());
        $lines[] = $this->opcache();

        return $lines;
    }

    /**
     * What the System page lists for "Can this server update itself?": the conditions that are not already a line of
     * the Server section (installed release, scheduler and disk space are), so nothing is said twice.
     *
     * @return list<Check>
     */
    public function details(): array
    {
        $cron = $this->cron();
        $lines = [];
        $lines[] = $this->signature->hasKey()
            ? Check::ok(__('Signature key'), __('Packages must be signed with your key (config/release-public-key.pem).'))
            : Check::bad(__('Signature key'), __('No public key (config/release-public-key.pem): no package can be verified, so none is installed.'));
        $missing = array_values(array_filter(['openssl', 'zip'], fn (string $extension) => ! extension_loaded($extension)));
        $lines[] = $missing === []
            ? Check::ok(__('PHP extensions'), 'openssl, zip')
            : Check::bad(__('PHP extensions'), __('Missing: :list', ['list' => implode(', ', $missing)]));
        $lines[] = $this->writable();
        array_push($lines, ...array_slice($cron, 1));
        $lines[] = $this->opcache();

        return $lines;
    }

    /** The first line that blocks an installation, or null when all is well. */
    public function blocking(): ?Check
    {
        foreach ($this->checks() as $check) {
            if ($check->status === Check::BAD) {
                return $check;
            }
        }

        return null;
    }

    private function writable(): Check
    {
        $this->paths->ensure();
        $locked = [];
        if (! is_dir($this->paths->root()) || ! is_writable($this->paths->root())) {
            $locked[] = 'storage/app/updates';
        }
        if (! is_writable(base_path())) {
            $locked[] = '/';
        }
        foreach (self::CODE_FOLDERS as $folder) {
            if (is_dir(base_path($folder)) && ! is_writable(base_path($folder))) {
                $locked[] = $folder;
            }
        }

        return $locked === []
            ? Check::ok(__('Writable folders'), __('The code folders can be replaced by the server.'))
            : Check::bad(__('Writable folders'), __('The web server cannot write in: :list. Check the permissions in your hosting panel.', ['list' => implode(', ', $locked)]));
    }

    private function disk(): Check
    {
        $free = @disk_free_space(base_path());
        if ($free === false) {
            return Check::info(__('Free disk space'), __('Not measurable.'));
        }
        $mb = (int) round($free / 1048576);
        $detail = __(':free MB free', ['free' => $mb]);

        return $mb < 300 ? Check::bad(__('Free disk space'), $detail.' · '.__('At least 300 MB are needed.')) : ($mb < 1000 ? Check::warn(__('Free disk space'), $detail) : Check::ok(__('Free disk space'), $detail));
    }

    /** @return list<Check> */
    private function cron(): array
    {
        $label = __('Scheduler');
        $beat = Heartbeat::last();
        $limit = 10;   // minutes without a heartbeat before the scheduler is called stopped
        if ($beat === null || now()->timestamp - $beat['at'] > $limit * 60) {
            return [Check::bad($label, __('Updates are installed by the cron, and it has not reported for :minutes minutes. The server must run "php artisan schedule:run" every minute.', ['minutes' => $limit]))];
        }
        $lines = [Check::ok($label, __('Running (last run :date)', ['date' => Format::at($beat['at'])->format('H:i')]))];
        if ($beat['php'] !== null) {
            $lines[] = version_compare($beat['php'], '8.4.0', '>=')
                ? Check::ok(__('PHP of the cron'), $beat['php'])
                : Check::bad(__('PHP of the cron'), __(':version: the cron must run PHP 8.4 or newer, like the website. Change it in the hosting panel.', ['version' => $beat['php']]));
        }
        if ($beat['memory'] !== null && $this->bytes($beat['memory']) !== -1 && $this->bytes($beat['memory']) < 128 * 1048576) {
            $lines[] = Check::warn(__('Memory of the cron'), __(':limit: 128M or more is advised.', ['limit' => $beat['memory']]));
        }

        return $lines;
    }

    private function opcache(): Check
    {
        $label = 'OPcache';
        if (! function_exists('opcache_get_status') || ! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)) {
            return Check::ok($label, __('Off or not installed: new files are used at once.'));
        }

        return ini_get('opcache.validate_timestamps') === '0'
            ? Check::warn($label, __('The server does not look for changed files (opcache.validate_timestamps=0): after an update, restart PHP from your hosting panel.'))
            : Check::ok($label, __('New files are picked up within seconds.'));
    }

    private function bytes(string $limit): int
    {
        $limit = trim($limit);
        if ($limit === '-1') {
            return -1;
        }
        $number = (int) $limit;

        return match (strtoupper(substr($limit, -1))) {
            'G' => $number * 1073741824,
            'M' => $number * 1048576,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
