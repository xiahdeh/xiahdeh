<?php

namespace Modules\Admin\Domain\Updates;

use Throwable;
use ZipArchive;

/**
 * Installs a verified release over the site, in two steps run by two different cron ticks (so the second one runs the
 * NEW code, never a mix of old and new files):
 *
 *   step 1 (apply):  verify the signature again, unpack into staging, work out what changes, back up every file that
 *                    will be replaced or removed, switch maintenance on, write the files (release.json last), drop the
 *                    cached configuration. Status: applied.
 *   step 2 (finish): clear the caches, run the migrations, check that the site boots; if anything fails the backup is
 *                    restored. Maintenance off, status: done.
 *
 * Never touched: .env, storage/, bootstrap/cache/, the database (see {@see ReleaseArchive::isProtected()}). A crash in
 * the middle is recovered at the next tick (the backup is complete before the first file is written). The database is
 * not rolled back: migrations follow the expand/contract rule (docs/UPGRADING.md) so older code still works with them.
 */
final class Installer
{
    public function __construct(
        private readonly UpdatePaths $paths,
        private readonly UpdateState $state,
        private readonly SiteOperations $site,
        private readonly ReleaseSignature $signature,
        private readonly string $root,
    ) {}

    /** The release id of the code on disk (release.json at the root of the site), or null for a development copy. */
    public function currentId(): ?string
    {
        $data = is_file($this->root.'/release.json') ? json_decode((string) @file_get_contents($this->root.'/release.json'), true) : null;
        $id = is_array($data) ? ($data['id'] ?? null) : null;

        return UpdatePaths::isValidId($id) ? $id : null;
    }

    /**
     * One cron tick: does the next step of whatever is waiting. Returns what was done, or null when nothing was.
     *
     * @return ?string applied | finished | rolled_back | failed | recovered
     */
    public function tick(): ?string
    {
        $this->paths->ensure();
        $lock = fopen($this->paths->lockFile(), 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return null; // another run is working
        }
        try {
            $state = $this->state->get();

            return match ($state['status']) {
                UpdateState::QUEUED => $state['command'] === 'rollback' ? $this->manualRollback($state) : $this->apply($state),
                UpdateState::APPLIED => $this->finish($state),
                // We hold the lock, so nobody is working: a run that died half-way. Put the site back as it was.
                UpdateState::APPLYING, UpdateState::FINISHING => $this->recover($state),
                default => null,
            };
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @param array<string, mixed> $state */
    private function apply(array $state): string
    {
        $target = $state['target'];
        $from = $this->currentId();
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::APPLYING, 'from' => $from, 'error' => null, 'was_down' => $this->site->isDown()]);
        $this->state->log("Installing {$target['id']} over ".($from ?? '?'));
        $backedUp = false; // until the backup is whole nothing on disk has been touched, so there is nothing to restore

        try {
            if ($from === null) {
                throw new UpdateRefused('This copy has no release.json: it is a development copy, not an installed release.');
            }
            $archive = $this->verified($target, $from);
            $this->checkDisk($archive);

            $staging = $this->paths->staging();
            $this->emptyDirectory($staging);
            $archive->extractTo($staging);
            $this->state->log('Package unpacked.');

            [$added, $changed, $removed] = $this->plan($archive, $staging);
            $this->backup($from, $archive->id, $added, $changed, $removed);
            $backedUp = true;
            $this->state->log(sprintf('Backup made (%d added, %d changed, %d removed).', count($added), count($changed), count($removed)));

            $bypass = $this->site->isDown() ? null : $this->site->maintenanceOn();
            $this->state->change(fn (array $s) => [...$s, 'bypass' => $bypass]);

            $this->writeFiles($staging, array_merge($added, $changed));
            foreach ($removed as $file) {
                @unlink($this->root.'/'.$file);
                $this->removeEmptyParents($file);
            }
            $this->dropBootstrapCache();
            $this->placeFile($staging.'/release.json', $this->root.'/release.json'); // last: only now the site "is" the new release
            file_put_contents($this->paths->installedFilesFile(), (string) json_encode($archive->files), LOCK_EX);
            $archive->close();

            $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::APPLIED]);
            $this->state->log('Files written. Waiting for the second step (migrations and checks).');

            return 'applied';
        } catch (Throwable $e) {
            return $this->abort($from, $target['id'] ?? null, $e, $backedUp);
        }
    }

    /** @param array<string, mixed> $state */
    private function finish(array $state): string
    {
        $from = $state['from'];
        $toId = $state['target']['id'] ?? null;
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::FINISHING]);

        try {
            $this->site->clearCaches();
            $this->state->log('Caches cleared.');
            $this->site->migrate();
            $this->state->log('Migrations done.');
            $problem = $this->site->health();
            if ($problem !== null) {
                throw new UpdateRefused('The new release does not start properly: '.$problem);
            }
        } catch (Throwable $e) {
            return $this->abort($from, $toId, $e);
        }

        $this->state->log($this->site->rebuildCaches() ? 'Caches rebuilt.' : 'The caches could not be rebuilt: the site runs uncached until "Refresh the caches" is pressed on the System page.');
        if (! $state['was_down']) {
            $this->site->maintenanceOff();
        }
        $this->emptyDirectory($this->paths->staging());
        if ($toId !== null) {
            @unlink($this->paths->packagePath($toId));
            @unlink($this->paths->signaturePath($toId));
        }
        $this->pruneBackups();
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::DONE, 'command' => null, 'finished_at' => time(), 'error' => null, 'bypass' => null]);
        $this->state->log("Release {$toId} installed.");
        $this->site->notify('done', $from, $toId, null);

        return 'finished';
    }

    /** @param array<string, mixed> $state */
    private function manualRollback(array $state): string
    {
        $back = $state['target']['id'] ?? null;
        $from = $this->currentId();
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::APPLYING, 'from' => $from, 'error' => null, 'was_down' => $this->site->isDown()]);

        try {
            if (! is_string($back) || ! is_file($this->paths->backupPath($back))) {
                throw new UpdateRefused('There is no backup to go back to.');
            }
            $bypass = $this->site->isDown() ? null : $this->site->maintenanceOn();
            $this->state->change(fn (array $s) => [...$s, 'bypass' => $bypass]);
            $this->restore($back);
            $this->site->clearCaches();
            $problem = $this->site->health();
            if ($problem !== null) {
                throw new UpdateRefused('The previous release does not start properly: '.$problem);
            }
        } catch (Throwable $e) {
            $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::FAILED, 'error' => $e->getMessage(), 'finished_at' => time()]);
            $this->state->log('Going back failed: '.$e->getMessage());
            $this->site->notify('failed', $from, $back, $e->getMessage());

            return 'failed';
        }

        if (! $state['was_down']) {
            $this->site->maintenanceOff();
        }
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::ROLLED_BACK, 'command' => null, 'finished_at' => time(), 'error' => null, 'bypass' => null]);
        $this->state->log("Went back to release {$back} (the database keeps its migrations).");
        $this->site->notify('rolled_back', $from, $back, null);

        return 'rolled_back';
    }

    /** @param array<string, mixed> $state */
    private function recover(array $state): string
    {
        $from = $state['from'];
        $this->state->log('A previous run stopped half-way: restoring the backup.');

        return $this->abort($from, $state['target']['id'] ?? null, new UpdateRefused('The installation was interrupted.'));
    }

    /** Puts the previous release back (when a backup exists), reopens the site, records the failure. */
    private function abort(?string $from, ?string $toId, Throwable $e, bool $filesMayHaveChanged = true): string
    {
        $this->state->log('Stopped: '.$e->getMessage());
        $restored = false;
        try {
            if ($filesMayHaveChanged && $from !== null && is_file($this->paths->backupPath($from))) {
                $this->restore($from);
                $this->site->clearCaches();
                $restored = true;
                $this->state->log("Release {$from} restored.");
            }
        } catch (Throwable $restoreError) {
            $this->state->log('The backup could not be restored: '.$restoreError->getMessage());
        }

        $state = $this->state->get();
        if (! $state['was_down']) {
            try {
                $this->site->maintenanceOff();
            } catch (Throwable) {
                // nothing more can be done here; the state below tells the administrator
            }
        }
        $this->emptyDirectory($this->paths->staging());
        // Nothing was changed (refused before the first file) = the update simply failed; files put back = rolled back.
        $status = $restored ? UpdateState::ROLLED_BACK : UpdateState::FAILED;
        $this->state->change(fn (array $s) => [...$s, 'status' => $status, 'command' => null, 'finished_at' => time(), 'error' => $e->getMessage(), 'bypass' => null]);
        $this->site->notify($status, $from, $toId, $e->getMessage());

        return $restored ? 'rolled_back' : 'failed';
    }

    /**
     * @param  array<string, mixed>  $target
     *
     * @throws UpdateRefused
     */
    private function verified(array $target, string $current): ReleaseArchive
    {
        $id = (string) ($target['id'] ?? '');
        $zip = $this->paths->packagePath($id);
        $sig = $this->paths->signaturePath($id);
        if (! is_file($zip) || ! is_file($sig)) {
            throw new UpdateRefused('The package or its signature is missing.');
        }
        $vouched = $this->signature->verify($zip, (string) file_get_contents($sig));
        if ($vouched === null || $vouched['id'] !== $id) {
            throw new UpdateRefused('The signature of the package does not verify. Nothing was installed.');
        }
        $archive = ReleaseArchive::open($zip);
        if ($archive->id !== $vouched['id'] || $archive->type !== $vouched['type']) {
            $archive->close();
            throw new UpdateRefused('The package does not match what its signature vouches for.');
        }
        if (version_compare($archive->id, $current, '<=')) {
            $archive->close();
            throw new UpdateRefused('This release is not newer than the installed one.');
        }

        return $archive;
    }

    /** @throws UpdateRefused */
    private function checkDisk(ReleaseArchive $archive): void
    {
        $free = @disk_free_space($this->root);
        if ($free !== false && $free < $archive->bytes * 2.5) {
            throw new UpdateRefused('Not enough free disk space to install this release safely.');
        }
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: list<string>} files added, files changed, files removed
     */
    private function plan(ReleaseArchive $archive, string $staging): array
    {
        $added = [];
        $changed = [];
        foreach ($archive->files as $file) {
            $current = $this->root.'/'.$file;
            if ($file === 'release.json') {
                continue; // written last, always
            }
            if (! is_file($current)) {
                $added[] = $file;
            } elseif (hash_file('sha256', $current) !== hash_file('sha256', $staging.'/'.$file)) {
                $changed[] = $file;
            }
        }

        $previous = is_file($this->paths->installedFilesFile()) ? json_decode((string) @file_get_contents($this->paths->installedFilesFile()), true) : [];
        $removed = [];
        foreach (array_diff(is_array($previous) ? $previous : [], $archive->files) as $file) {
            if (is_string($file) && ReleaseArchive::isSafeName($file) && ! ReleaseArchive::isProtected($file) && is_file($this->root.'/'.$file)) {
                $removed[] = $file;
            }
        }

        return [$added, $changed, $removed];
    }

    /**
     * Zips what is about to be replaced or removed, with a backup.json that says how to undo the rest. Built under a
     * temporary name and renamed when complete, so a backup that exists is a backup that is whole.
     *
     * @param  list<string>  $added
     * @param  list<string>  $changed
     * @param  list<string>  $removed
     */
    private function backup(string $from, string $to, array $added, array $changed, array $removed): void
    {
        $final = $this->paths->backupPath($from);
        $partial = $final.'.part';
        foreach ([$final, $partial] as $stale) {
            if (is_file($stale)) {
                unlink($stale);
            }
        }

        $zip = new ZipArchive;
        if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new UpdateRefused('The backup file cannot be created.');
        }
        foreach (array_merge($changed, $removed, ['release.json']) as $file) {
            if (is_file($this->root.'/'.$file)) {
                $zip->addFile($this->root.'/'.$file, 'files/'.$file);
            }
        }
        $previous = is_file($this->paths->installedFilesFile()) ? json_decode((string) @file_get_contents($this->paths->installedFilesFile()), true) : null;
        $zip->addFromString('backup.json', (string) json_encode(['from' => $from, 'to' => $to, 'added' => $added, 'restore' => array_merge($changed, $removed, ['release.json']), 'previous_files' => is_array($previous) ? $previous : null]));
        if (! $zip->close() || ! @rename($partial, $final)) {
            @unlink($partial);
            throw new UpdateRefused('The backup could not be written (disk full?).');
        }
    }

    /** Puts back the release whose backup is `backups/xiahdeh-<id>.zip`. @throws UpdateRefused */
    private function restore(string $id): void
    {
        $zip = new ZipArchive;
        if ($zip->open($this->paths->backupPath($id), ZipArchive::RDONLY) !== true) {
            throw new UpdateRefused('The backup cannot be opened.');
        }
        $info = json_decode((string) $zip->getFromName('backup.json'), true);
        if (! is_array($info)) {
            $zip->close();
            throw new UpdateRefused('The backup is damaged.');
        }

        $restore = array_values(array_filter((array) ($info['restore'] ?? []), fn ($f) => is_string($f) && $f !== 'release.json' && ReleaseArchive::isSafeName($f) && ! ReleaseArchive::isProtected($f)));
        foreach ($restore as $file) {
            $stream = $zip->getStream('files/'.$file);
            if ($stream === false) {
                continue;
            }
            $this->placeStream($stream, $this->root.'/'.$file);
            fclose($stream);
        }
        foreach ((array) ($info['added'] ?? []) as $file) {
            if (is_string($file) && ReleaseArchive::isSafeName($file) && ! ReleaseArchive::isProtected($file)) {
                @unlink($this->root.'/'.$file);
                $this->removeEmptyParents($file);
            }
        }
        $this->dropBootstrapCache();
        if (($stream = $zip->getStream('files/release.json')) !== false) {
            $this->placeStream($stream, $this->root.'/release.json');
            fclose($stream);
        }
        if (is_array($info['previous_files'] ?? null)) {
            file_put_contents($this->paths->installedFilesFile(), (string) json_encode($info['previous_files']), LOCK_EX);
        }
        $zip->close();
    }

    /** @param list<string> $files */
    private function writeFiles(string $staging, array $files): void
    {
        foreach ($files as $file) {
            $this->placeFile($staging.'/'.$file, $this->root.'/'.$file);
        }
    }

    /** Copies a file next to its destination under a temporary name, then renames it over: never a half-written file. */
    private function placeFile(string $source, string $destination): void
    {
        $handle = @fopen($source, 'rb');
        if ($handle === false) {
            throw new UpdateRefused('A file of the release cannot be read: '.basename($source));
        }
        try {
            $this->placeStream($handle, $destination);
        } finally {
            fclose($handle);
        }
    }

    /** @param resource $stream */
    private function placeStream($stream, string $destination): void
    {
        $directory = dirname($destination);
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new UpdateRefused('A folder cannot be created: '.$this->relative($directory));
        }
        $temporary = $destination.'.upd-tmp';
        $out = @fopen($temporary, 'wb');
        if ($out === false) {
            throw new UpdateRefused('A file cannot be written (permissions?): '.$this->relative($destination));
        }
        $copied = stream_copy_to_stream($stream, $out);
        $closed = fclose($out);
        if ($copied === false || ! $closed || ! @rename($temporary, $destination)) {
            @unlink($temporary);
            throw new UpdateRefused('A file cannot be replaced (disk full or permissions?): '.$this->relative($destination));
        }
    }

    /** Cached configuration, routes and package lists describe the OLD release: they are rebuilt on demand. */
    private function dropBootstrapCache(): void
    {
        foreach (glob($this->root.'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function removeEmptyParents(string $file): void
    {
        $directory = dirname($file);
        while ($directory !== '.' && $directory !== '' && str_contains($directory, '/')) {
            if (! @rmdir($this->root.'/'.$directory)) {
                return;
            }
            $directory = dirname($directory);
        }
    }

    private function pruneBackups(): void
    {
        $backups = glob($this->paths->backups().'/xiahdeh-*.zip') ?: [];
        usort($backups, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($backups, 2) as $old) {
            @unlink($old);
        }
    }

    private function emptyDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
    }

    private function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $this->root), '/');

        return ltrim(str_starts_with($path, $root) ? substr($path, strlen($root)) : $path, '/');
    }
}
