<?php

namespace Modules\Admin\Domain\Actions;

use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Updates\ReleaseFeed;
use Modules\Admin\Domain\Updates\ReleaseSignature;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Domain\Updates\UpdateState;

/**
 * First asks the release repository for a newer signed release when one is configured (ReleaseFeed: it puts the verified
 * package in the incoming folder). Then looks in the incoming folder (`storage/app/updates/incoming`, where a release ZIP
 * and its `.sig` file are also dropped by FTP, the fallback way) for a release newer than the installed one, and records the
 * newest in the update state. A package counts only if its signature verifies against the public key and its file name is
 * the one the signature vouches for. Nothing is installed here.
 */
final class CheckForUpdate
{
    public function __construct(
        private readonly UpdatePaths $paths,
        private readonly UpdateState $state,
        private readonly ReleaseSignature $signature,
        private readonly ReleaseInfo $release,
        private readonly ReleaseFeed $feed,
    ) {}

    /**
     * @param  bool  $force  ask the repository even if it was asked a few minutes ago (the "Check" button)
     * @return bool true when a newer verified release is waiting to be installed
     */
    public function __invoke(bool $force = false): bool
    {
        $this->paths->ensure();
        $this->feed->pull($force);
        $current = $this->release->id() ?? '0';
        $newest = null;
        foreach ($this->dropped() as $candidate) {
            if (version_compare($candidate['id'], $current, '>') && ($newest === null || version_compare($candidate['id'], $newest['id'], '>'))) {
                $newest = $candidate;
            }
        }
        if ($newest !== null) {
            $newest['checked_at'] = time();
        }
        $this->state->change(fn (array $s) => [...$s, 'available' => $newest]);

        return $newest !== null;
    }

    /** Verified packages in the incoming folder. @return list<array{id: string, type: string}> */
    private function dropped(): array
    {
        $found = [];
        foreach (glob($this->paths->incoming().'/xiahdeh-*.zip') ?: [] as $zip) {
            $sig = is_file($zip.'.sig') ? (string) file_get_contents($zip.'.sig') : '';
            $vouched = $this->signature->verify($zip, $sig);
            // The file must be named after the release the signature vouches for (compared by name: glob and Windows paths differ in separators).
            if ($vouched !== null && basename($zip) === basename($this->paths->packagePath($vouched['id']))) {
                $found[] = ['id' => $vouched['id'], 'type' => $vouched['type']];
            }
        }

        return $found;
    }
}
