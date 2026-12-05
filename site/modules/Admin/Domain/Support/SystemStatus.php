<?php

namespace Modules\Admin\Domain\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Domain\Updates\EngineUpdater;
use Modules\Core\Module\ModuleRegistry;
use Modules\Core\Support\Format;
use Modules\Core\Support\Version;
use Throwable;

/**
 * Everything the System page reports, as lines of {@see Check}: the application, the server, the modules, the outside
 * services. Read-only; never reveals a secret (a key is only "set" or "not set"). Outside production a "not ideal"
 * setting (debug on, mails written to the log…) is plain information, because that is what a development copy looks like.
 */
final class SystemStatus
{
    /** The scheduler is considered stopped when it has not reported for this many minutes. */
    private const CRON_STALE_MINUTES = 10;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly PendingMigrations $pending,
    ) {}

    /**
     * @return array<string, list<Check>> section title (already translated) => lines
     */
    public function sections(): array
    {
        // The installed version and the release waiting are in the release block of the page, the site's state in its
        // maintenance banner and button: no "Application" section repeating them.
        return [
            __('Security') => $this->security(),
            __('Server') => $this->server(),
            __('Modules') => $this->modules(),
            __('Services') => $this->services(),
        ];
    }

    /** The address that lets an administrator in while the site is in maintenance, or null. */
    public function maintenanceBypassUrl(): ?string
    {
        $file = storage_path('framework/down');
        if (! is_file($file)) {
            return null;
        }
        $secret = (json_decode((string) file_get_contents($file), true)['secret'] ?? null);

        return is_string($secret) && $secret !== '' ? url('/'.$secret) : null;
    }

    /**
     * The latest failed jobs: what failed, on which queue, when, and why (first line of the error).
     *
     * @return list<array{name: string, queue: string, at: string, error: string}>
     */
    public function failedJobs(int $limit = 10): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return [];
        }
        $jobs = [];
        foreach (DB::table('failed_jobs')->orderByDesc('id')->limit($limit)->get() as $row) {
            $payload = json_decode((string) $row->payload, true);
            $jobs[] = [
                'name' => is_array($payload) && is_string($payload['displayName'] ?? null) ? $payload['displayName'] : __('Unknown job'),
                'queue' => (string) $row->queue,
                'at' => $this->dateTime((string) $row->failed_at),
                'error' => mb_substr(trim((string) strtok((string) $row->exception, "\n")), 0, 200),
            ];
        }

        return $jobs;
    }

    private function dateTime(string $value): string
    {
        try {
            return Carbon::parse($value)->format('d/m/Y H:i');
        } catch (Throwable) {
            return $value;
        }
    }

    /** @return list<Check> */
    private function security(): array
    {
        $lines = [];
        $production = app()->environment('production');
        $lines[] = $production ? Check::ok(__('Environment'), 'production') : Check::info(__('Environment'), (string) app()->environment());
        $lines[] = ! config('app.debug')
            ? Check::ok(__('Debug mode'), __('Off'))
            : ($production ? Check::bad(__('Debug mode'), __('On in production: error pages show the code and settings. Set APP_DEBUG=false.')) : Check::info(__('Debug mode'), __('On (fine on a development copy)')));
        $https = str_starts_with((string) config('app.url'), 'https://');
        $lines[] = $https ? Check::ok(__('Secure address'), __('APP_URL uses https')) : ($production ? Check::bad(__('Secure address'), __('APP_URL does not start with https://')) : Check::info(__('Secure address'), (string) config('app.url')));
        $secure = (bool) config('session.secure');
        $lines[] = $secure ? Check::ok(__('Secure cookies'), __('Sessions only travel over https')) : ($production ? Check::warn(__('Secure cookies'), __('Set SESSION_SECURE_COOKIE=true.')) : Check::info(__('Secure cookies'), __('Off')));

        // Known vulnerabilities are not repeated here: the "Security flaws" fold below asks the registry and lists them.

        return $lines;
    }

    /** @return list<Check> */
    private function server(): array
    {
        $production = app()->environment('production');
        $lines = [];

        $lines[] = version_compare(PHP_VERSION, '8.4.0', '>=') ? Check::ok('PHP', PHP_VERSION) : Check::bad('PHP', __(':version: the application needs 8.4 or newer.', ['version' => PHP_VERSION]));

        try {
            DB::connection()->getPdo();
            $lines[] = Check::ok(__('Database'), (string) DB::connection()->getDriverName());
            $pending = $this->pending->count();
            $lines[] = $pending === 0
                ? Check::ok(__('Migrations'), __('Up to date'))
                : Check::warn(__('Migrations'), trans_choice(':count migration waits to run (button below).|:count migrations wait to run (button below).', $pending));
        } catch (Throwable) {
            $lines[] = Check::bad(__('Database'), __('The database does not answer.'));
        }

        $lines[] = $this->cron($production);
        $lines[] = $this->queue();
        $lines[] = $this->mail($production);

        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $name => $path) {
            $lines[] = is_writable($path) ? Check::ok(__('Writable folder'), $name) : Check::bad(__('Writable folder'), __(':folder is not writable by the web server.', ['folder' => $name]));
        }
        $lines[] = $this->disk();

        return $lines;
    }

    private function cron(bool $production): Check
    {
        $label = __('Scheduler');
        $last = Heartbeat::last()['at'] ?? null;
        if ($last === null) {
            return $production
                ? Check::bad($label, __('No run recorded. The server must run "php artisan schedule:run" every minute.'))
                : Check::info($label, __('No run recorded (normal on a development copy).'));
        }
        $minutes = (int) floor((now()->timestamp - $last) / 60);

        return $minutes > self::CRON_STALE_MINUTES
            ? ($production ? Check::bad($label, __('Last run :minutes minutes ago: the scheduler seems stopped.', ['minutes' => $minutes])) : Check::info($label, __('Last run :minutes minutes ago.', ['minutes' => $minutes])))
            : Check::ok($label, __('Running (last run :date)', ['date' => Format::at($last)->format('H:i')]));
    }

    private function queue(): Check
    {
        $label = __('Queue');
        $connection = (string) config('queue.default');
        if ($connection === 'sync') {
            return Check::info($label, __('Jobs run immediately (no waiting line).'));
        }
        try {
            $waiting = Queue::size();
        } catch (Throwable) {
            $waiting = null;
        }
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $detail = $connection.($waiting === null ? '' : ' · '.trans_choice(':count job waiting|:count jobs waiting', $waiting));
        if ($failed > 0) {
            return Check::warn($label, $detail.' · '.trans_choice(':count job failed (button below).|:count jobs failed (button below).', $failed));
        }

        return Check::ok($label, $detail);
    }

    private function mail(bool $production): Check
    {
        $label = __('E-mail');
        $mailer = (string) config('mail.default');

        return in_array($mailer, ['log', 'array'], true)
            ? ($production ? Check::bad($label, __('Mails are written to a file, not sent (mailer ":mailer").', ['mailer' => $mailer])) : Check::info($label, __('Written to the log, not sent (mailer ":mailer").', ['mailer' => $mailer])))
            : Check::ok($label, $mailer);
    }

    private function disk(): Check
    {
        $label = __('Disk space');
        try {
            $root = config('filesystems.disks.'.config('xiahdeh.files_disk').'.root');
            if (! is_string($root) || ! is_dir($root)) {
                return Check::info($label, __('Not measurable for this storage.'));
            }
            $free = (float) disk_free_space($root);
            $total = (float) disk_total_space($root);
        } catch (Throwable) {
            return Check::info($label, __('Not measurable for this storage.'));
        }
        if ($total <= 0) {
            return Check::info($label, __('Not measurable for this storage.'));
        }
        $percent = (int) round($free / $total * 100);
        $detail = __(':free free of :total (:percent%)', ['free' => $this->size($free), 'total' => $this->size($total), 'percent' => $percent]);

        // Free space: 30 % and more is fine, from 20 % it is worth a look, below that it is a problem.
        return $percent >= 30 ? Check::ok($label, $detail) : ($percent >= 20 ? Check::warn($label, $detail) : Check::bad($label, $detail));
    }

    /** @return list<Check> */
    private function modules(): array
    {
        $lines = [Check::ok('Core', __('Loaded'))];
        foreach ($this->registry->all() as $slug => $module) {
            $name = ucfirst($slug);
            $lines[] = match ($module['status']) {
                ModuleRegistry::LOADED => Check::ok($name, __('Loaded')),
                ModuleRegistry::DISABLED => Check::info($name, __('Off: :reason', ['reason' => (string) $module['error']])),
                default => Check::bad($name, __('Failed: :reason', ['reason' => (string) $module['error']])),
            };
        }

        return $lines;
    }

    /** @return list<Check> */
    private function services(): array
    {
        $production = app()->environment('production');
        $set = fn (string $key): bool => is_string(config($key)) && config($key) !== '';
        $lines = [$this->engine()];
        if (($updater = $this->engineUpdater()) !== null) {
            $lines[] = $updater;
        }

        $turnstile = $set('xiahdeh.turnstile.site_key') && $set('xiahdeh.turnstile.secret');
        $lines[] = $turnstile
            ? Check::ok(__('Anti-robot check'), 'Cloudflare Turnstile')
            : ($production ? Check::warn(__('Anti-robot check'), __('Turnstile keys are not set: the public form refuses every analysis.')) : Check::info(__('Anti-robot check'), __('Not set up (the public form stays closed).')));
        $lines[] = $set('xiahdeh.update.repo')
            ? Check::ok(__('Release repository'), (string) config('xiahdeh.update.repo'))
            : Check::info(__('Release repository'), __('No release repository: updates come from the incoming folder only.'));

        return $lines;
    }

    /** The scan engine: does it answer, and does it run the same version as the site (they ship together). */
    private function engine(): Check
    {
        $label = __('Scan engine');
        $url = rtrim((string) config('xiahdeh.engine.url'), '/');
        $key = config('xiahdeh.engine.key');
        if ($url === '' || ! is_string($key) || $key === '') {
            return Check::bad($label, __('ENGINE_URL or ENGINE_API_KEY is not set.'));
        }
        try {
            $response = Http::withHeaders(['X-API-Key' => $key])->acceptJson()->timeout(3)->get($url.'/v1/me');
        } catch (Throwable) {
            return Check::bad($label, __('The engine does not answer.'));
        }
        if (! $response->successful()) {
            return Check::bad($label, __('The engine refused the key of the site (:status).', ['status' => $response->status()]));
        }
        $version = $response->json('version');
        if (! is_string($version)) {
            return Check::warn($label, __('Answers, but does not tell its version.'));
        }

        return $version === Version::current()
            ? Check::ok($label, $version)
            : Check::warn($label, __('Version :engine, the site is :site: the server installs the matching engine by itself (a few minutes), or rebuild and redeploy the images.', ['engine' => $version, 'site' => Version::current()]));
    }

    /** The engine updater of the server (server/engine-update.sh): did it run lately, and how did its last run end? Null when not mounted (development). */
    private function engineUpdater(): ?Check
    {
        $updater = app(EngineUpdater::class);
        if ($updater->directory() === null) {
            return null;
        }
        $label = __('Engine updates');
        $status = $updater->status();
        if ($status === null) {
            return Check::warn($label, __('The updater of the server has not run yet (server/install-updater.sh).'));
        }
        $age = time() - $status['checked_at'];
        if ($age > EngineUpdater::STALE_SECONDS) {
            return Check::warn($label, __('The updater of the server has not run for :minutes minutes.', ['minutes' => intdiv($age, 60)]));
        }

        return $status['ok'] ? Check::ok($label, $status['message']) : Check::bad($label, $status['message']);
    }

    private function size(float $bytes): string
    {
        return $bytes >= 1073741824 ? round($bytes / 1073741824, 1).' GB' : round($bytes / 1048576).' MB';
    }
}
