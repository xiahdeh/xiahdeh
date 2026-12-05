<?php

namespace Modules\Scans\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Scans\Domain\Support\Grade;
use Modules\Scans\Domain\Support\MailBlock;
use Symfony\Component\Mime\Email;

/**
 * The e-mail of a scheduled analysis. It is a follow-up, not a report: what matters is where the site stands NOW and how it moved
 * since the previous analysis. As on the page: the quality, the details (web chart and scores, with the moves since the previous analysis), the history of the
 * analyses of that address, then the action plan with EVERY unmet rule (not only the first five). The rest stays in the report,
 * one click away.
 */
class ScheduleReportMail extends Mailable
{
    /**
     * @param  array<string, int|null>  $scores
     * @param  ?array<string, int|null>  $previous  the scores of the previous analysis of this address, null for the first one
     * @param  list<array<string, mixed>>  $history  every finished analysis of the address for the same owner, oldest first (the last one is this analysis)
     * @param  ?array<string, mixed>  $plan  see ActionPlan::for()
     */
    public function __construct(
        public readonly string $host,
        public readonly string $link,
        public readonly array $scores,
        public readonly ?array $previous,
        public readonly array $history,
        public readonly ?string $meta = null,
        public readonly ?array $plan = null,
    ) {}

    public function envelope(): Envelope
    {
        $delta = MailBlock::delta($this->scores['quality'] ?? null, $this->previous['quality'] ?? null);

        return new Envelope(subject: __('Follow-up of :host: :score%:delta', [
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
                ? __('Quality :score%, :change since the previous analysis.', ['score' => $this->scores['quality'] ?? '–', 'change' => $delta['text']])
                : __('First analysis of this address: the next ones will show how it evolves.'),
            'verdict' => Grade::verdict($this->scores['quality'] ?? null),
            'qualityBlock' => MailBlock::render('quality', $data),
            'detailsBlock' => MailBlock::render('details', $data),
            'trendBlock' => count($this->history) > 1 ? MailBlock::render('trend', ['history' => $this->history]) : null,
            'planBlock' => $this->plan === null ? null : MailBlock::render('plan', ['plan' => $this->plan]),
            'signature' => __((string) config('xiahdeh.mail.signature')),
        ]);
    }

    /** The pictures of the charts travel inside the message (a mail client does not draw SVG). */
    public function build(): static
    {
        $this->withSymfonyMessage(function (Email $message) {
            $message->addPart(MailBlock::radar($this->scores, app()->getLocale()));
            if (count($this->history) > 1) {
                $message->addPart(MailBlock::history($this->history));
            }
        });

        return $this;
    }
}
