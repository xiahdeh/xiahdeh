<?php

namespace Modules\Admin\Domain\Updates;

use Throwable;

/**
 * The link between the site and the engine updater of the server (server/engine-update.sh, run by systemd on the HOST).
 *
 * The engine is a Docker image, and the site container has no access to Docker (on purpose): it can only ASK. After a release
 * is installed it drops an empty file in the trigger folder; the host sees it, looks for a newer signed engine package (the
 * same release, built by bin/release.ps1) and installs it. Nothing in that file is ever read, and the host verifies the
 * signature itself, so a compromised site cannot make the server run foreign code.
 *
 * The folder is mounted in the container (XIAHDEH_ENGINE_UPDATES_DIR=/updates); without it (development) nothing happens.
 */
final class EngineUpdater
{
    /** An updater that has not run for this long (it runs every 5 minutes) is considered stopped. */
    public const STALE_SECONDS = 1200;

    public function directory(): ?string
    {
        $dir = config('xiahdeh.update.engine_dir');

        return is_string($dir) && $dir !== '' && is_dir($dir) ? rtrim($dir, '/\\') : null;
    }

    /** Asks the host to look for a new engine now. Never throws: the site update itself must not depend on it. */
    public function request(): bool
    {
        $dir = $this->directory();
        if ($dir === null || ! is_dir($dir.'/trigger') || ! is_writable($dir.'/trigger')) {
            return false;
        }
        try {
            return file_put_contents($dir.'/trigger/site-'.time(), '') !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * What the updater wrote after its last run, or null when it never ran (or the folder is not mounted).
     *
     * @return ?array{checked_at: int, ok: bool, message: string, current: string, installed: ?string, failed: ?string}
     */
    public function status(): ?array
    {
        $dir = $this->directory();
        $data = $dir !== null && is_file($dir.'/status.json') ? json_decode((string) file_get_contents($dir.'/status.json'), true) : null;
        if (! is_array($data) || ! isset($data['checked_at'])) {
            return null;
        }

        return [
            'checked_at' => (int) $data['checked_at'],
            'ok' => (bool) ($data['ok'] ?? false),
            'message' => mb_substr((string) ($data['message'] ?? ''), 0, 300),
            'current' => (string) ($data['current'] ?? ''),
            'installed' => isset($data['installed']) ? (string) $data['installed'] : null,
            'failed' => isset($data['failed']) ? (string) $data['failed'] : null,
        ];
    }
}
