<?php

namespace Modules\Scans\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Scans\Domain\Support\Grade;
use Modules\Scans\Domain\Support\MailBlock;
use Symfony\Component\Mime\Email;

/**
 * The e-mail of a one-shot analysis (a visitor's, or one an administrator asked to send): the report in short, with the way to the
 * full page. As on the page: the quality, the details (web chart and scores), the history when the address was analysed before, then
 * the action plan.
 */
class ScanReportMail extends Mailable
{
    /**
     * @param  array<string, int|null>  $scores
     * @param  ?array<string, mixed>  $plan  see ActionPlan::for()
     * @param  list<array<string, mixed>>  $history  every finished analysis of the address for the same owner, oldest first
     */
    public function __construct(
        public readonly string $host,
        public readonly string $link,
        public readonly bool $failed,
        public readonly array $scores = [],
        public readonly ?array $plan = null,
        public readonly array $history = [],
        public readonly ?string $pdf = null,
        public readonly ?string $meta = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    public function content(): Content
    {
        $data = ['scores' => $this->scores];

        return new Content(markdown: 'scans::mail.report', text: 'scans::mail.report-text', with: [
            'title' => $this->title(),
            'preheader' => $this->failed ? null : Grade::verdict($this->scores['quality'] ?? null),
            'qualityBlock' => MailBlock::render('quality', $data),
            'detailsBlock' => MailBlock::render('details', $data),
            'trendBlock' => count($this->history) > 1 ? MailBlock::render('trend', ['history' => $this->history]) : null,
            'planBlock' => $this->plan === null ? null : MailBlock::render('plan', ['plan' => $this->plan]),
            'bookingBlock' => MailBlock::render('booking'),
            'signature' => __((string) config('xiahdeh.mail.signature')),
        ]);
    }

    private function title(): string
    {
        return $this->failed
            ? __('Your analysis of :host could not be completed', ['host' => $this->host])
            : __('Your analysis of :host is ready', ['host' => $this->host]);
    }

    /** The report as a PDF, when the engine could print it; without it the link is enough. */
    public function attachments(): array
    {
        return $this->pdf === null ? [] : [
            Attachment::fromData(fn () => (string) $this->pdf, 'analyse-'.(preg_replace('/[^a-z0-9.-]+/', '-', strtolower($this->host)) ?: 'site').'.pdf')->withMime('application/pdf'),
        ];
    }

    /** The pictures of the charts travel inside the message (a mail client does not draw SVG). */
    public function build(): static
    {
        if (! $this->failed) {
            $this->withSymfonyMessage(function (Email $message) {
                $message->addPart(MailBlock::radar($this->scores, app()->getLocale()));
                if (count($this->history) > 1) {
                    $message->addPart(MailBlock::history($this->history));
                }
            });
        }

        return $this;
    }
}
