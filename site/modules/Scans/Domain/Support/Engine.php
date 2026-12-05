<?php

namespace Modules\Scans\Domain\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Client of the scan engine (the Node API, contract in api/docs/openapi.yaml). The API key never leaves the server.
 * Every method returns the decoded JSON or throws {@see EngineException}. The site holds the engine's admin key and
 * tags each scan with an `owner` (the user's id); who may see what is decided here, see {@see ScanAccess}.
 */
final class Engine
{
    public function __construct(
        private readonly string $url,
        private readonly ?string $key,
        private readonly int $timeout = 10,
    ) {}

    /** The engine as seen by visitors: its "public" client (a scan needs an e-mail and a consent, and only that client's scans are visible). */
    public static function forVisitors(): self
    {
        return new self((string) config('xiahdeh.engine.url'), config('xiahdeh.engine.public_key'), (int) config('xiahdeh.engine.timeout'));
    }

    /**
     * A scan asked by a signed-in user. `$recipients` get the report by e-mail once it is done (administrators only: the
     * addresses come from them, not from a visitor who agreed to it).
     *
     * @param  list<string>  $recipients
     * @return array{id: string, token: string, status: string, position: int}
     */
    public function createScan(string $url, string $locale, ?string $owner = null, array $recipients = []): array
    {
        return $this->send(fn (PendingRequest $http) => $http->post('/v1/scans', array_filter([
            'url' => $url, 'locale' => $locale, 'owner' => $owner, 'recipients' => $recipients ?: null,
        ], fn ($value) => $value !== null)));
    }

    /**
     * Many addresses at once (lowest priority); `$recipients` get the report of each of them.
     *
     * @param  list<string>  $urls
     * @param  list<string>  $recipients
     * @return array{accepted: list<array{id: string, token: string, url: string}>, rejected: list<array{url: string, reason: string}>}
     */
    public function createBulk(array $urls, ?string $owner = null, array $recipients = []): array
    {
        return $this->send(fn (PendingRequest $http) => $http->post('/v1/scans/bulk', array_filter([
            'urls' => $urls,
            'owner' => $owner,
            'recipients' => $recipients === [] ? null : $recipients,
        ], fn ($value) => $value !== null)));
    }

    /**
     * A scan asked by a visitor: the report will be sent to `$email`, who agreed to it.
     *
     * @return array{id: string, token: string, status: string, position: int}
     */
    public function createVisitorScan(string $url, string $email, string $locale): array
    {
        return $this->send(fn (PendingRequest $http) => $http->post('/v1/scans', ['url' => $url, 'email' => $email, 'locale' => $locale, 'consent' => true]));
    }

    /**
     * What a report page may show, reached by the scan's secret token (no internal id, no e-mail).
     *
     * @return ?array{scan: array<string, mixed>, position: int, report: ?array<string, mixed>, history: list<array<string, mixed>>} null when no such scan exists
     */
    public function publicScan(string $token): ?array
    {
        return self::withSeries($this->orNull(fn (PendingRequest $http) => $http->get('/v1/public/'.$token)));
    }

    /** Stops the scan whose token this is (the visitor waiting for it can do it). False when it is already over. */
    public function cancelByToken(string $token): bool
    {
        return $this->succeeded(fn (PendingRequest $http) => $http->post('/v1/public/'.$token.'/cancel'));
    }

    /** The engine client this key belongs to: its id tells the site's own scans from the ones partners make through the API. @return array{id: string, name: string, role: string} */
    public function me(): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/v1/me'));
    }

    /**
     * @param  array{status?: string, owner?: string, pinned?: bool, kind?: string, q?: string, schedule?: string, client?: string, not_client?: string}  $filters  owner and kind may list several values, comma-separated
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function scans(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        $query = array_filter([...$filters, 'pinned' => ($filters['pinned'] ?? false) ? '1' : null, 'limit' => $limit, 'offset' => $offset], fn ($value) => $value !== null && $value !== '');

        return $this->send(fn (PendingRequest $http) => $http->get('/v1/scans', $query));
    }

    /**
     * Every scan of a bulk list, in the order they were asked (`batch` is the identifier the engine gave to the list).
     *
     * @return list<array<string, mixed>>
     */
    public function batch(string $batch): array
    {
        $scans = [];
        do {
            $page = $this->scans(['batch' => $batch], 200, count($scans));
            $scans = [...$scans, ...$page['items']];
        } while ($page['items'] !== [] && count($scans) < $page['total']);

        return array_reverse($scans);
    }

    /** @return ?array{scan: array<string, mixed>, report: ?array<string, mixed>, history: list<array<string, mixed>>} null when the scan does not exist */
    public function scan(string $id): ?array
    {
        return self::withSeries($this->orNull(fn (PendingRequest $http) => $http->get('/v1/scans/'.$id)));
    }

    /** The engine may omit the series (an older engine, a scan not finished): the pages always find a `history`. */
    private static function withSeries(?array $data): ?array
    {
        return $data === null ? null : [...$data, 'history' => $data['history'] ?? []];
    }

    /** False when the scan is already over (or does not exist). */
    public function cancel(string $id): bool
    {
        return $this->succeeded(fn (PendingRequest $http) => $http->post('/v1/scans/'.$id.'/cancel'));
    }

    public function delete(string $id): bool
    {
        return $this->succeeded(fn (PendingRequest $http) => $http->delete('/v1/scans/'.$id));
    }

    public function pin(string $id, bool $pinned): bool
    {
        return $this->succeeded(fn (PendingRequest $http) => $http->post('/v1/scans/'.$id.'/pin', ['pinned' => $pinned]));
    }

    /** @return list<array<string, mixed>> */
    public function schedules(?string $owner = null): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/v1/schedules', array_filter(['owner' => $owner])))['items'] ?? [];
    }

    /** @return ?array<string, mixed> */
    public function schedule(string $id): ?array
    {
        return $this->orNull(fn (PendingRequest $http) => $http->get('/v1/schedules/'.$id));
    }

    /**
     * @param  array<string, mixed>  $fields  name, url, frequency, time, day, month, timezone, recipients, locale, active, owner
     * @return array<string, mixed>
     */
    public function createSchedule(array $fields): array
    {
        return $this->send(fn (PendingRequest $http) => $http->post('/v1/schedules', $fields));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function updateSchedule(string $id, array $fields): array
    {
        return $this->send(fn (PendingRequest $http) => $http->patch('/v1/schedules/'.$id, $fields));
    }

    public function deleteSchedule(string $id): bool
    {
        return $this->succeeded(fn (PendingRequest $http) => $http->delete('/v1/schedules/'.$id));
    }

    /** @return array{id: string, token: string, status: string, position: int} */
    public function runSchedule(string $id): array
    {
        return $this->send(fn (PendingRequest $http) => $http->post('/v1/schedules/'.$id.'/run'));
    }

    /** The decoded JSON, or null when the engine says "not found". */
    private function orNull(callable $call): ?array
    {
        try {
            return $this->send($call);
        } catch (EngineException $e) {
            if ($e->errorCode === 'not_found') {
                return null;
            }
            throw $e;
        }
    }

    /** True when done; false when the engine says "not found" or "not cancelable" (the thing is gone or already over). */
    private function succeeded(callable $call): bool
    {
        try {
            $this->send($call);

            return true;
        } catch (EngineException $e) {
            if (in_array($e->errorCode, ['not_found', 'not_cancelable'], true)) {
                return false;
            }
            throw $e;
        }
    }

    /**
     * A report page printed to PDF by the engine's browser (the page is sent as one self-contained HTML document).
     * Throws {@see EngineException} with the code "busy" when the engine cannot make one right now: try again shortly.
     */
    public function pdf(string $html): string
    {
        return $this->response(fn (PendingRequest $http) => $http->timeout(60)->post('/v1/pdf', ['html' => $html]))->body();
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function send(callable $call): array
    {
        return (array) $this->response($call)->json();
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function response(callable $call): Response
    {
        if ($this->key === null || $this->key === '') {
            throw EngineException::unavailable('no API key configured');
        }

        try {
            $response = $call(Http::baseUrl($this->url)
                ->withHeaders(['X-API-Key' => $this->key])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout($this->timeout));
        } catch (ConnectionException $e) {
            throw EngineException::unavailable($e->getMessage());
        }

        if ($response->successful()) {
            return $response;
        }
        if ($response->status() === 503 && $response->json('error') === 'busy') {
            throw EngineException::rejected('busy');
        }
        // 401/403 mean our key is wrong and 429 the engine's rate limit: those are ours to fix, not the visitor's to read.
        // The 429 that is the user's doing is their own queue being full or too many schedules.
        $own = $response->status() === 429 && in_array($response->json('error'), ['too_many_pending', 'too_many_schedules'], true);
        if ($response->clientError() && ($own || ! in_array($response->status(), [401, 403, 429], true))) {
            throw EngineException::rejected((string) ($response->json('error') ?? 'rejected'));
        }

        throw EngineException::unavailable('HTTP '.$response->status());
    }
}
