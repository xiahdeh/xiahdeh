<?php

namespace Modules\Core\Support;

/**
 * The version of the application, shown in the menu and on the System page. It is ONE number for the whole product (the
 * site and the scan engine in ../api carry the same one): `YYYY.MM.DD`, plus a counter ("2026.12.04.2") for a second
 * version the same day. `bin/version.ps1` writes it to `site/VERSION` and `api/package.json`; a test keeps them equal.
 * An installed release also carries its id in `release.json` (written by the release script), which wins: the menu and the
 * update screen then never disagree.
 */
final class Version
{
    /** What a version looks like. Never a time. */
    public const PATTERN = '/^\d{4}\.\d{2}\.\d{2}(\.\d{1,6})?$/';

    public static function current(): string
    {
        return self::release() ?? self::fromFile(base_path('VERSION')) ?? date('Y.m.d');
    }

    /** The id of the release this copy was built from (release.json), or null for a development copy. */
    public static function release(?string $file = null): ?string
    {
        $file ??= base_path('release.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $id = is_array($data) ? ($data['id'] ?? null) : null;

        return is_string($id) && preg_match(self::PATTERN, $id) === 1 ? $id : null;
    }

    private static function fromFile(string $file): ?string
    {
        $value = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }
}
