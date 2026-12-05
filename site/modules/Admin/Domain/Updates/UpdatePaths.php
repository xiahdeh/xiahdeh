<?php

namespace Modules\Admin\Domain\Updates;

/**
 * Where the update system keeps its files: `storage/app/updates` (never reachable by a web address). Nothing here
 * lives in the database on purpose: an update changes the database, so its own state must not depend on it.
 */
final class UpdatePaths
{
    private readonly string $root;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? storage_path('app/updates'), '/\\');
    }

    public function root(): string
    {
        return $this->root;
    }

    /** Verified or waiting release packages (`xiahdeh-<id>.zip` + `xiahdeh-<id>.zip.sig`), downloaded or dropped by FTP. */
    public function incoming(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'incoming';
    }

    /** The release being installed, unpacked. Emptied at the start and the end of every installation. */
    public function staging(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'staging';
    }

    /** One zip per installed release: the files it replaced or removed, to go back. */
    public function backups(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'backups';
    }

    public function stateFile(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'state.json';
    }

    public function settingsFile(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'settings.json';
    }

    /** The last answer of the package check (versions, advisories) and the advisories already announced. */
    public function packagesFile(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'packages.json';
    }

    public function lockFile(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'update.lock';
    }

    /** The list of files of the installed release, so the next one can remove what disappeared. */
    public function installedFilesFile(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'installed-files.json';
    }

    /** Creates the working folders (and a deny-all .htaccess in case the storage folder is ever exposed). */
    public function ensure(): void
    {
        foreach ([$this->root, $this->incoming(), $this->staging(), $this->backups()] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
        $guard = $this->root.DIRECTORY_SEPARATOR.'.htaccess';
        if (is_dir($this->root) && ! is_file($guard)) {
            @file_put_contents($guard, "Require all denied\nDeny from all\n");
        }
    }

    public function packagePath(string $id): string
    {
        return $this->incoming().DIRECTORY_SEPARATOR.'xiahdeh-'.self::safeId($id).'.zip';
    }

    public function signaturePath(string $id): string
    {
        return $this->packagePath($id).'.sig';
    }

    public function backupPath(string $id): string
    {
        return $this->backups().DIRECTORY_SEPARATOR.'xiahdeh-'.self::safeId($id).'.zip';
    }

    /** A release id is only digits and dots (2026.11.22.1530): anything else never reaches a file name. */
    public static function isValidId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^\d{4}\.\d{2}\.\d{2}(\.\d{1,6})?$/', $id) === 1;
    }

    public static function safeId(string $id): string
    {
        if (! self::isValidId($id)) {
            throw new \InvalidArgumentException('Invalid release id.');
        }

        return $id;
    }
}
