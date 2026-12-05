<?php

namespace Modules\Scans\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Scans\Domain\Support\Grade;
use Modules\Scans\Domain\Support\MailBlock;

/** The e-mail of a one-shot analysis (a visitor's, or one an administrator asked to send): the report in short, with the way to the full page. */
class ScanReportMail extends Mailable
{
    /**
     * @param  array<string, int|null>  $scores
     * @param  list<array{title?: string, why?: string}>  $actions
     */
    public function __construct(
        public readonly string $host,
        public readonly string $link,
        public readonly bool $failed,
        public readonly array $scores = [],
        public readonly ?string $summary = null,
        public readonly array $actions = [],
        public readonly ?string $pdf = null,
        public readonly ?string $meta = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    public function content(): Content
    {
        return new Content(markdown: 'scans::mail.report', text: 'scans::mail.report-text', with: [
            'title' => $this->title(),
            'preheader' => $this->failed ? null : Grade::verdict($this->scores['quality'] ?? null),
            'qualityBlock' => MailBlock::render('quality', ['scores' => $this->scores]),
            'pillarsBlock' => MailBlock::render('pillars', ['scores' => $this->scores]),
            'actionsBlock' => $this->actions === [] ? null : MailBlock::render('actions', ['actions' => $this->actions]),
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
}
