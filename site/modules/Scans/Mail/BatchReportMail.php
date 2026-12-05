<?php

namespace Modules\Scans\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Scans\Domain\Support\MailBlock;

/**
 * One e-mail for a whole list of analyses (a bulk request with recipients), sent when the last of them is settled: a link to
 * the report of each one instead of one message per analysis. The detail stays in the reports.
 */
class BatchReportMail extends Mailable
{
    /**
     * @param  list<array{host: string, link: string, status: string, quality: ?int}>  $rows  status: done | failed
     */
    public function __construct(public readonly array $rows) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your :count analyses are finished', ['count' => count($this->rows)]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'scans::mail.batch', text: 'scans::mail.batch-text', with: [
            'count' => count($this->rows),
            'preheader' => __(':done of :count analyses are ready to read.', ['done' => count(array_filter($this->rows, fn (array $row) => $row['status'] === 'done')), 'count' => count($this->rows)]),
            'listBlock' => MailBlock::render('batch', ['rows' => $this->rows]),
            'rows' => $this->rows,
            'signature' => __((string) config('xiahdeh.mail.signature')),
        ]);
    }
}
