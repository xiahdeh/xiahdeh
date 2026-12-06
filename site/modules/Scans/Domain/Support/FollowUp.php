<?php

namespace Modules\Scans\Domain\Support;

use Illuminate\Support\Facades\Mail;
use Modules\Scans\Mail\ScheduleReportMail;

/**
 * The follow-up e-mail of a scheduled analysis: where the site stands and how it moved, never the detail of the report. Sent by the
 * engine's "finished" call, and again on demand from the schedules page (the last analysis of a schedule, to its recipients).
 */
final class FollowUp
{
    public function __construct(private readonly Engine $engine) {}

    /**
     * One message to all the recipients (a failure cannot leave half of them served and then served twice by a retry). The history comes
     * from the engine: when it cannot be read this throws, so a follow-up is never sent without its comparison.
     *
     * @param  list<string>  $recipients
     * @return bool false when the analysis no longer exists or has no report to speak of: nothing was sent
     *
     * @throws EngineException
     */
    public function send(string $scanId, array $recipients, string $locale): bool
    {
        $data = $this->engine->scan($scanId);
        if ($data === null || $recipients === [] || ($data['scan']['status'] ?? null) !== 'done') {
            return false;
        }

        $scan = $data['scan'];
        $scores = is_array($scan['scores'] ?? null) ? $scan['scores'] : [];
        $history = array_values(array_filter($data['history'], fn ($point) => isset($point['finishedAt'])));
        $position = array_search($scanId, array_column($history, 'id'), true);
        if ($position === false) {   // the series should end with this very analysis: add it when the engine left it out
            $history[] = ['id' => $scanId, 'finishedAt' => $scan['finishedAt'] ?? now()->getTimestampMs(), 'scores' => $scores];
            $position = count($history) - 1;
        }
        $previous = $history[$position - 1] ?? null;

        Mail::to($recipients)->locale($locale)->send(new ScheduleReportMail(
            host: is_string($scan['host'] ?? null) ? $scan['host'] : '',
            link: route('visitor.show', ['token' => is_string($scan['token'] ?? null) ? $scan['token'] : '']),
            scores: $scores,
            previous: is_array($previous) ? ($previous['scores'] ?? null) : null,
            history: $history,
            meta: implode(' · ', array_column(ScanTags::for($scan, false), 'text')),
            plan: ActionPlan::for($scores, $data['report'] ?? [], $locale, null),   // a follow-up lists every unmet rule
        ));

        return true;
    }
}
