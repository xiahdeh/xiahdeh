<?php

namespace Modules\Scans\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Modules\Accounts\Domain\Models\User;
use Modules\Core\Support\Locales;
use Modules\Scans\Domain\Notifications\AnalysisFinished;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ReportPdf;
use Modules\Scans\Domain\Support\ScanTags;
use Modules\Scans\Mail\ScanReportMail;
use Modules\Scans\Mail\ScheduleReportMail;

/**
 * The engine's "scan finished / failed" call (docs: api/docs/README.md, "Webhook"). It is authenticated by the HMAC
 * signature of the body, never by a session. A visitor's scan sends the report e-mail; so does a scan with recipients (a one-shot
 * report, or the follow-up of a schedule); the user who asked for a scan also gets a bell entry. Any failure answers 5xx so the
 * engine tries again later (it keeps the event for a week), and a repeated delivery is recognised by its event id.
 */
class EngineWebhookController extends Controller
{
    private const MAX_AGE_SECONDS = 300;

    private const DEDUPE_DAYS = 8;

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->signatureIsValid($request)) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        $eventKey = 'engine-event:'.$request->header('X-Xiahdeh-Event-Id');
        if (! is_array($payload) || ! in_array($payload['event'] ?? null, ['scan.finished', 'scan.failed'], true)) {
            return response()->json(['error' => 'unsupported_event'], 400);
        }
        if (Cache::has($eventKey)) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        $owner = $this->owner($payload);
        $recipients = $this->recipients($payload, $owner);
        if ($recipients !== []) {
            ($payload['kind'] ?? null) === 'schedule' ? $this->sendFollowUp($payload, $recipients) : $this->sendReport($payload, $recipients);
        }
        $owner?->notify(new AnalysisFinished(
            is_string($payload['host'] ?? null) ? $payload['host'] : '',
            $payload['event'] === 'scan.failed',
            $payload['event'] === 'scan.failed' || ! is_string($payload['scanId'] ?? null) ? route('scans.create') : route('scans.show', ['id' => $payload['scanId']]),
        ));
        Cache::put($eventKey, true, now()->addDays(self::DEDUPE_DAYS));

        return response()->json(['ok' => true]);
    }

    /** The account that asked for a scan made from the site (never a visitor, nor a partner calling the API with its own owner labels). */
    private function owner(array $payload): ?User
    {
        $owner = $payload['owner'] ?? null;
        if (($payload['kind'] ?? null) === 'public' || ! is_string($owner) || ! ctype_digit($owner)) {
            return null;
        }

        return User::query()->find((int) $owner);
    }

    /**
     * Who gets the e-mail: the visitor of a public scan (also when it failed, so they are not left waiting), or the
     * recipients chosen for a manual or scheduled scan (only when it finished: a failure is seen in the list and in the bell).
     * The owner's own address is left out when they turned the e-mail off for these reports. Other scans (bulk, API partners
     * without recipients) send nothing.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function recipients(array $payload, ?User $owner): array
    {
        $valid = fn ($mail) => is_string($mail) && filter_var($mail, FILTER_VALIDATE_EMAIL) !== false;

        if (($payload['kind'] ?? null) === 'public') {
            return $valid($payload['email'] ?? null) ? [$payload['email']] : [];
        }
        if ($payload['event'] !== 'scan.finished' || ! is_array($payload['recipients'] ?? null)) {
            return [];
        }

        $recipients = array_slice(array_values(array_filter($payload['recipients'], $valid)), 0, 10);
        if ($owner !== null && ! $owner->wantsNotification(AnalysisFinished::category(), 'email')) {
            $recipients = array_values(array_filter($recipients, fn (string $mail) => mb_strtolower($mail) !== mb_strtolower($owner->email)));
        }

        return $recipients;
    }

    private function signatureIsValid(Request $request): bool
    {
        $timestamp = (string) $request->header('X-Xiahdeh-Timestamp');
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        // The sender is one of two engine clients, each with its own secret: the call is valid if it matches either.
        $valid = false;
        foreach ((array) config('xiahdeh.engine.webhook_secrets') as $secret) {
            $valid = hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), (string) $secret), (string) $request->header('X-Xiahdeh-Signature')) || $valid;
        }

        return $valid;
    }

    /** @param  array<string, mixed>  $payload */
    private function localeOf(array $payload): string
    {
        return is_string($payload['locale'] ?? null) && Locales::supports($payload['locale']) ? $payload['locale'] : config('app.locale');
    }

    /**
     * The follow-up of a scheduled analysis: where the site stands and how it moved, never the detail of the report. The history
     * comes from the engine; when it cannot be read the answer is 5xx and the engine tries again, so a follow-up is never sent
     * without its comparison. A scan deleted since sends nothing.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $recipients  one message to all of them: a failure cannot leave half of them served and then served twice by the retry
     */
    private function sendFollowUp(array $payload, array $recipients): void
    {
        $scanId = is_string($payload['scanId'] ?? null) ? $payload['scanId'] : '';
        $data = $scanId === '' ? null : app(Engine::class)->scan($scanId);
        if ($data === null) {
            return;
        }

        $scores = is_array($data['scan']['scores'] ?? null) ? $data['scan']['scores'] : (is_array($payload['scores'] ?? null) ? $payload['scores'] : []);
        $history = array_values(array_filter($data['history'], fn ($point) => isset($point['finishedAt'])));
        $position = array_search($scanId, array_column($history, 'id'), true);
        if ($position === false) {   // the series should end with this very analysis: add it when the engine left it out
            $history[] = ['id' => $scanId, 'finishedAt' => $data['scan']['finishedAt'] ?? now()->getTimestampMs(), 'scores' => $scores];
            $position = count($history) - 1;
        }
        $previous = $history[$position - 1] ?? null;
        $token = is_string($payload['token'] ?? null) ? $payload['token'] : '';

        Mail::to($recipients)->locale($this->localeOf($payload))->send(new ScheduleReportMail(
            host: is_string($payload['host'] ?? null) ? $payload['host'] : '',
            link: route('visitor.show', ['token' => $token]),
            scores: $scores,
            previous: is_array($previous) ? ($previous['scores'] ?? null) : null,
            history: $history,
            meta: implode(' · ', array_column(ScanTags::for($data['scan'], false), 'text')),
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $recipients  one message to all of them: a failure cannot leave half of them served and then served twice by the retry
     */
    private function sendReport(array $payload, array $recipients): void
    {
        $token = is_string($payload['token'] ?? null) ? $payload['token'] : '';
        $failed = $payload['event'] === 'scan.failed';
        $locale = $this->localeOf($payload);

        // The summary and the first actions come from the report, and the PDF is printed from it; without them the e-mail
        // still carries the scores and the link (the PDF is skipped when the engine is busy printing or short of memory).
        $report = [];
        $pdf = null;
        $meta = null;
        if (! $failed) {
            try {
                $data = app(Engine::class)->publicScan($token);
                $report = $data['report'] ?? [];
                if (is_array($data['scan'] ?? null)) {
                    $meta = implode(' · ', array_column(ScanTags::for($data['scan'], false, null, is_string($report['engineVersion'] ?? null) ? $report['engineVersion'] : null), 'text'));
                }
                if ($report !== [] && is_array($data['scan'] ?? null)) {
                    $pdf = app(ReportPdf::class)->make($data['scan'], $report, $data['history'], $locale, $token);
                }
            } catch (EngineException $e) {
                report($e);
            }
        }

        Mail::to($recipients)->locale($locale)->send(new ScanReportMail(
            host: is_string($payload['host'] ?? null) ? $payload['host'] : '',
            link: $failed ? route('visitor.form') : route('visitor.show', ['token' => $token]),
            failed: $failed,
            scores: is_array($payload['scores'] ?? null) ? $payload['scores'] : [],
            summary: $report['analysis']['summary'] ?? null,
            actions: $report['analysis']['actions'] ?? [],
            pdf: $pdf,
            meta: $meta,
        ));
    }
}
