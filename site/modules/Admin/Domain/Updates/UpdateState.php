<?php

namespace Modules\Admin\Domain\Updates;

/**
 * The state of the update system, in one JSON file (see {@see UpdatePaths}). Every change is made under an exclusive
 * file lock, so the web page and the cron never overwrite each other.
 *
 * status: idle | queued | applying | applied | finishing | done | failed | rolled_back
 * command: install | rollback (what a "queued" status asks for)
 */
final class UpdateState
{
    public const IDLE = 'idle';

    public const QUEUED = 'queued';

    public const APPLYING = 'applying';

    public const APPLIED = 'applied';

    public const FINISHING = 'finishing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const ROLLED_BACK = 'rolled_back';

    private const MAX_LOG = 200;

    public function __construct(private readonly UpdatePaths $paths) {}

    /**
     * @return array{status: string, command: ?string, target: ?array<string, mixed>, from: ?string, requested_by: ?string, requested_at: ?int, auto: bool, finished_at: ?int, error: ?string, bypass: ?string, was_down: bool, available: ?array<string, mixed>, feed: ?array<string, mixed>, log: list<array{0: int, 1: string}>}
     */
    public function get(): array
    {
        $raw = is_file($this->paths->stateFile()) ? json_decode((string) @file_get_contents($this->paths->stateFile()), true) : null;

        return array_merge($this->blank(), is_array($raw) ? $raw : []);
    }

    /** Changes the state atomically: the callback receives the current state and returns the new one. */
    public function change(callable $callback): void
    {
        $this->paths->ensure();
        $handle = fopen($this->paths->stateFile(), 'c+');
        if ($handle === false) {
            throw new \RuntimeException('The update state cannot be written.');
        }
        try {
            flock($handle, LOCK_EX);
            $raw = json_decode((string) stream_get_contents($handle), true);
            $new = $callback(array_merge($this->blank(), is_array($raw) ? $raw : []));
            $new['log'] = array_slice($new['log'] ?? [], -self::MAX_LOG);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($new, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    public function log(string $message): void
    {
        $this->change(function (array $state) use ($message): array {
            $state['log'][] = [time(), mb_substr($message, 0, 400)];

            return $state;
        });
    }

    public function status(): string
    {
        return $this->get()['status'];
    }

    /** Is an installation under way (queued, applying, applied, finishing)? */
    public function busy(): bool
    {
        return in_array($this->status(), [self::QUEUED, self::APPLYING, self::APPLIED, self::FINISHING], true);
    }

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return ['status' => self::IDLE, 'command' => null, 'target' => null, 'from' => null, 'requested_by' => null, 'requested_at' => null, 'auto' => false, 'finished_at' => null, 'error' => null, 'bypass' => null, 'was_down' => false, 'available' => null, 'feed' => null, 'log' => []];
    }
}
