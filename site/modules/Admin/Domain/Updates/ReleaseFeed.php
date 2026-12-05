<?php

namespace Modules\Admin\Domain\Updates;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\Admin\Domain\Support\ReleaseInfo;
use RuntimeException;
use Throwable;

/**
 * Fetches the newest release from the GitHub Releases of the project's repository and puts it, verified, in the
 * incoming folder, where the rest of the update system (check, install, roll back) already works.
 *
 * The download channel is NOT trusted: a package is kept only if its signature verifies against the public key of the
 * application, names the release it was fetched as, and fits the size limit. Whatever else the repository, the network or
 * a stolen token could serve is deleted. The token is read-only and is sent to api.github.com only; the file itself is
 * fetched from GitHub's download hosts WITHOUT it. Nothing is installed here.
 */
final class ReleaseFeed
{
    private const API = 'https://api.github.com';

    /** Between two lookups of the scheduler or of an opened page (the "Check" button always asks). */
    private const MIN_INTERVAL = 600;

    private const REPO_PATTERN = '/^[A-Za-z0-9_.-]{1,100}\/[A-Za-z0-9_.-]{1,100}$/';

    private const SIGNATURE_MAX_BYTES = 8192;

    public function __construct(
        private readonly UpdatePaths $paths,
        private readonly UpdateState $state,
        private readonly ReleaseSignature $signature,
        private readonly ReleaseInfo $release,
    ) {}

    public function repo(): ?string
    {
        $repo = config('xiahdeh.update.repo');

        return is_string($repo) && preg_match(self::REPO_PATTERN, $repo) === 1 ? $repo : null;
    }

    /** A development copy (no release.json) never updates itself, and without a repository there is nothing to ask. */
    public function enabled(): bool
    {
        return $this->repo() !== null && $this->release->id() !== null;
    }

    /**
     * Looks for a newer signed release and downloads it. Never throws: a failure is recorded in the state (shown on the System page).
     *
     * @return bool true when a new verified package was just put in the incoming folder
     */
    public function pull(bool $force = false): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $feed = $this->state->get()['feed'] ?? null;
        if (! $force && is_array($feed) && time() - (int) ($feed['checked_at'] ?? 0) < self::MIN_INTERVAL) {
            return false;
        }

        try {
            $fetched = $this->fetchNewest();
            $this->record(true, null);
            $this->prune();

            return $fetched;
        } catch (Throwable $e) {
            $this->record(false, mb_substr($e->getMessage(), 0, 300));

            return false;
        }
    }

    private function fetchNewest(): bool
    {
        $current = (string) $this->release->id();
        $repo = (string) $this->repo();
        $releases = $this->http()->get(self::API.'/repos/'.$repo.'/releases', ['per_page' => 20])->throw()->json();
        if (! is_array($releases)) {
            throw new RuntimeException('Unexpected answer from the release server.');
        }

        $best = null;
        foreach ($releases as $release) {
            $candidate = $this->candidate($release);
            if ($candidate !== null && version_compare($candidate['id'], $current, '>') && ($best === null || version_compare($candidate['id'], $best['id'], '>'))) {
                $best = $candidate;
            }
        }
        if ($best === null || $this->alreadyHave($best['id'])) {
            return false;
        }

        $this->paths->ensure();
        $zip = $this->paths->packagePath($best['id']);
        $sig = $this->paths->signaturePath($best['id']);
        $partZip = $zip.'.part';
        $partSig = $sig.'.part';
        try {
            $this->download($best['sig'], self::SIGNATURE_MAX_BYTES, $partSig);
            $this->download($best['zip'], (int) config('xiahdeh.update.max_mb', 150) * 1024 * 1024, $partZip);
            $vouched = $this->signature->verify($partZip, (string) file_get_contents($partSig));
            if ($vouched === null || $vouched['id'] !== $best['id']) {
                throw new RuntimeException('The downloaded release '.$best['id'].' does not carry a valid signature: it was deleted.');
            }
            rename($partZip, $zip);
            rename($partSig, $sig);
        } finally {
            @unlink($partZip);
            @unlink($partSig);
        }
        $this->state->log('Release '.$best['id'].' downloaded and verified.');

        return true;
    }

    /**
     * One entry of the releases list reduced to what is needed, or null when it is not a usable release.
     *
     * @return ?array{id: string, zip: array{id: int, size: int}, sig: array{id: int, size: int}}
     */
    private function candidate(mixed $release): ?array
    {
        if (! is_array($release) || ! empty($release['draft']) || ! empty($release['prerelease'])) {
            return null;
        }
        $tag = (string) ($release['tag_name'] ?? '');
        $id = str_starts_with($tag, 'v') ? substr($tag, 1) : '';
        if (! UpdatePaths::isValidId($id)) {
            return null;
        }
        $assets = [];
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            if (is_array($asset) && isset($asset['name'], $asset['id'], $asset['size']) && is_int($asset['id']) && is_int($asset['size'])) {
                $assets[(string) $asset['name']] = ['id' => $asset['id'], 'size' => $asset['size']];
            }
        }
        $zip = $assets['xiahdeh-'.$id.'.zip'] ?? null;
        $sig = $assets['xiahdeh-'.$id.'.zip.sig'] ?? null;

        return $zip && $sig ? ['id' => $id, 'zip' => $zip, 'sig' => $sig] : null;
    }

    /** Is the verified package already in the incoming folder? */
    private function alreadyHave(string $id): bool
    {
        $zip = $this->paths->packagePath($id);
        $sig = $this->paths->signaturePath($id);

        return is_file($zip) && is_file($sig) && $this->signature->verify($zip, (string) file_get_contents($sig)) !== null;
    }

    /**
     * Downloads one asset: the API answers with a redirect to a signed address on GitHub's download hosts, which is
     * followed by hand so the token is never sent there and no other host can be reached.
     *
     * @param  array{id: int, size: int}  $asset
     */
    private function download(array $asset, int $max, string $destination): void
    {
        if ($asset['size'] < 1 || $asset['size'] > $max) {
            throw new RuntimeException('A release file has an unreasonable size ('.$asset['size'].' bytes).');
        }
        $answer = $this->http()->replaceHeaders(['Accept' => 'application/octet-stream'])->withoutRedirecting()
            ->get(self::API.'/repos/'.$this->repo().'/releases/assets/'.$asset['id']);
        $location = $answer->header('Location');
        if (! in_array($answer->status(), [301, 302, 303, 307, 308], true) || $location === '') {
            throw new RuntimeException('The release server did not point to the file (HTTP '.$answer->status().').');
        }
        $parts = parse_url($location);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port']) || ! str_ends_with($host, '.githubusercontent.com')) {
            throw new RuntimeException('The release server pointed to an address that is not allowed.');
        }

        // No token here, no redirect, a hard time limit; the sink writes straight to disk.
        $file = Http::withHeaders(['User-Agent' => 'xiahdeh-updater'])->withOptions(['sink' => $destination])->withoutRedirecting()->timeout(180)->get($location);
        if (! $file->successful() || ! is_file($destination) || filesize($destination) !== $asset['size']) {
            @unlink($destination);
            throw new RuntimeException('The release file could not be downloaded completely.');
        }
    }

    private function http(): PendingRequest
    {
        $request = Http::withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'xiahdeh-updater'])->timeout(30);
        $token = config('xiahdeh.update.token');

        return is_string($token) && $token !== '' ? $request->withToken($token) : $request;
    }

    /** What the System page shows: when the source was last asked, and when it last answered. @return ?array{checked_at: int, last_ok_at: ?int, error: ?string} */
    public function status(): ?array
    {
        $feed = $this->state->get()['feed'] ?? null;

        return is_array($feed) ? ['checked_at' => (int) ($feed['checked_at'] ?? 0), 'last_ok_at' => isset($feed['last_ok_at']) ? (int) $feed['last_ok_at'] : null, 'error' => is_string($feed['error'] ?? null) ? $feed['error'] : null] : null;
    }

    private function record(bool $ok, ?string $error): void
    {
        $this->state->change(function (array $state) use ($ok, $error): array {
            $previous = is_array($state['feed'] ?? null) ? $state['feed'] : [];
            $state['feed'] = ['checked_at' => time(), 'last_ok_at' => $ok ? time() : ($previous['last_ok_at'] ?? null), 'error' => $error];

            return $state;
        });
    }

    /** Packages older than the installed release are of no use any more: they would only fill the disk. */
    private function prune(): void
    {
        $current = (string) $this->release->id();
        foreach (glob($this->paths->incoming().'/xiahdeh-*.zip') ?: [] as $zip) {
            if (preg_match('/^xiahdeh-(.+)\.zip$/', basename($zip), $m) === 1 && UpdatePaths::isValidId($m[1]) && version_compare($m[1], $current, '<')) {
                @unlink($zip);
                @unlink($zip.'.sig');
            }
        }
    }
}
