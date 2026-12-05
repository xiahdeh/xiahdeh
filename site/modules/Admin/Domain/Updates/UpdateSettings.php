<?php

namespace Modules\Admin\Domain\Updates;

/** The administrator's choices about updates, in a JSON file next to the update state (not in the database, see UpdatePaths). */
final class UpdateSettings
{
    /** Nothing is installed without a click. */
    public const OFF = 'off';

    /** Releases flagged "patch" (security and bug fixes) are installed by themselves, at night. */
    public const PATCH = 'patch';

    /** Every verified release is installed by itself, at night. */
    public const ALL = 'all';

    public function __construct(private readonly UpdatePaths $paths) {}

    public function mode(): string
    {
        $raw = is_file($this->paths->settingsFile()) ? json_decode((string) @file_get_contents($this->paths->settingsFile()), true) : null;
        $mode = is_array($raw) ? ($raw['auto'] ?? self::OFF) : self::OFF;

        return in_array($mode, [self::OFF, self::PATCH, self::ALL], true) ? $mode : self::OFF;
    }

    public function setMode(string $mode): void
    {
        if (! in_array($mode, [self::OFF, self::PATCH, self::ALL], true)) {
            throw new \InvalidArgumentException('Unknown automatic update mode.');
        }
        $this->paths->ensure();
        file_put_contents($this->paths->settingsFile(), (string) json_encode(['auto' => $mode]), LOCK_EX);
    }

    /** May a release of this type be installed without a click? */
    public function allowsAutomatic(string $type): bool
    {
        return match ($this->mode()) {
            self::ALL => true,
            self::PATCH => $type === 'patch',
            default => false,
        };
    }
}
