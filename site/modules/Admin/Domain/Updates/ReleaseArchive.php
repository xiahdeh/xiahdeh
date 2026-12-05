<?php

namespace Modules\Admin\Domain\Updates;

use ZipArchive;

/**
 * A release package (zip), checked entry by entry before anything is unpacked: no path that climbs out of the site
 * (`..`, absolute, drive letters, backslashes), no symbolic link, no more files or bytes than a real release can have
 * (zip bomb), and a `release.json` that says which release it is. Signature checking is a separate step
 * ({@see ReleaseSignature}); this one protects against a malformed or hostile archive even when it is signed.
 */
final class ReleaseArchive
{
    public const MAX_FILES = 60000;

    public const MAX_BYTES = 629145600; // 600 MB once unpacked

    /** @param list<string> $files the files of the release to install (protected paths already left out) */
    private function __construct(
        private readonly ZipArchive $zip,
        public readonly string $path,
        public readonly string $id,
        public readonly string $type,
        public readonly array $files,
        public readonly int $bytes,
    ) {}

    /** @throws UpdateRefused */
    public static function open(string $path): self
    {
        if (! class_exists(ZipArchive::class)) {
            throw new UpdateRefused('The PHP zip extension is missing.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UpdateRefused('The package is not a readable zip file.');
        }
        if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_FILES) {
            $zip->close();
            throw new UpdateRefused('The package has an unreasonable number of files.');
        }

        $files = [];
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (! self::isSafeName($name)) {
                $zip->close();
                throw new UpdateRefused("Unsafe path in the package: {$name}");
            }
            $zip->getExternalAttributesIndex($i, $opsys, $attributes);
            if ($opsys === ZipArchive::OPSYS_UNIX && ((($attributes >> 16) & 0170000) === 0120000)) {
                $zip->close();
                throw new UpdateRefused("Symbolic link in the package: {$name}");
            }
            $bytes += (int) ($zip->statIndex($i)['size'] ?? 0);
            if ($bytes > self::MAX_BYTES) {
                $zip->close();
                throw new UpdateRefused('The package is too big once unpacked.');
            }
            if (! str_ends_with($name, '/') && ! self::isProtected($name)) {
                $files[] = $name;
            }
        }

        $manifest = json_decode((string) $zip->getFromName('release.json'), true);
        $id = is_array($manifest) ? ($manifest['id'] ?? null) : null;
        $type = is_array($manifest) ? ($manifest['type'] ?? null) : null;
        if (! UpdatePaths::isValidId($id) || ! in_array($type, ReleaseSignature::TYPES, true)) {
            $zip->close();
            throw new UpdateRefused('The package has no valid release.json.');
        }

        return new self($zip, $path, $id, $type, $files, $bytes);
    }

    /** Files and folders that an update never writes, replaces or deletes: the site's own data and settings. */
    public static function isProtected(string $relative): bool
    {
        return $relative === '.env' || str_starts_with($relative, '.env.')
            || str_starts_with($relative, 'storage/')
            || str_starts_with($relative, 'bootstrap/cache/')
            || $relative === 'public/storage' || str_starts_with($relative, 'public/storage/')
            || str_ends_with($relative, '.sqlite');
    }

    public static function isSafeName(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
            return false;
        }
        foreach (explode('/', rtrim($name, '/')) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /** Unpacks the whole package into an empty folder. @throws UpdateRefused */
    public function extractTo(string $directory): void
    {
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true)) {
            throw new UpdateRefused('The staging folder cannot be created.');
        }
        if (! $this->zip->extractTo($directory)) {
            throw new UpdateRefused('The package could not be unpacked (disk full or folder not writable?).');
        }
    }

    public function close(): void
    {
        @$this->zip->close();
    }
}
