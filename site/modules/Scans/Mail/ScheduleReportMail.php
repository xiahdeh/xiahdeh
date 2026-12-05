<?php

namespace Modules\Scans\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Scans\Domain\Support\Grade;
use Modules\Scans\Domain\Support\MailBlock;

/**
 * The e-mail of a scheduled analysis. It is a follow-up, not a report: what matters is where the site stands NOW and how
 * it moved since the previous analysis (the bars of every analysis of that address, the pillars and sub-pillars that
 * moved). The detail of each point stays in the report, one click away.
 */
class ScheduleReportMail extends Mailable
{
    /** Analyses drawn in the progress bars (the most recent ones). */
    public const MAX_POINTS = 12;

    /**
     * @param  array<string, int|null>  $scores
     * @param  ?array<string, int|null>  $previous  the scores of the previous analysis of this address, null for the first one
     * @param  list<array<string, mixed>>  $history  every finished analysis of the address for the same owner, oldest first (the last one is this analysis)
     */
    public function __construct(
        public readonly string $host,
        public readonly string $link,
        public readonly array $scores,
        public readonly ?array $previous,
        public readonly array $history,
        public readonly ?string $meta = null,
    ) {}

    public function envelope(): Envelope
    {
        $delta = MailBlock::delta($this->scores['quality'] ?? null, $this->previous['quality'] ?? null);

        return new Envelope(subject: __('Follow-up of :host: :score/100:delta', [
            'host' => $this->host,
            'score' => $this->scores['quality'] ?? '–',
            'delta' => $delta ? ' ('.$delta['text'].')' : '',
        ]));
    }

    public function content(): Content
    {
        $delta = MailBlock::delta($this->scores['quality'] ?? null, $this->previous['quality'] ?? null);
        $data = ['scores' => $this->scores, 'previous' => $this->previous];

        return new Content(markdown: 'scans::mail.schedule', text: 'scans::mail.schedule-text', with: [
            'preheader' => $delta
                ? __('Quality :score/100, :change since the previous analysis.', ['score' => $this->scores['quality'] ?? '–', 'change' => $delta['text']])
                : __('First analysis of this address: the next ones will show how it evolves.'),
            'verdict' => Grade::verdict($this->scores['quality'] ?? null),
            'qualityBlock' => MailBlock::render('quality', $data),
            'pillarsBlock' => MailBlock::render('pillars', $data),
            'trendBlock' => count($this->history) > 1 ? MailBlock::render('trend', ['history' => $this->history, 'max' => self::MAX_POINTS]) : null,
            'changesBlock' => $this->previous === null ? null : MailBlock::render('changes', $data),
            'signature' => __((string) config('xiahdeh.mail.signature')),
        ]);
    }
}
