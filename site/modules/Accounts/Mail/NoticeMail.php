<?php

namespace Modules\Accounts\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A short transactional e-mail: a title, a few lines and optionally one button. The lines are plain text, never markdown. */
class NoticeMail extends Mailable
{
    /** @param  list<string>  $lines */
    public function __construct(
        public readonly string $title,
        public readonly array $lines,
        public readonly ?string $buttonLabel = null,
        public readonly ?string $buttonUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'accounts::mail.notice', text: 'accounts::mail.notice-text', with: ['preheader' => $this->lines[0] ?? null, 'signature' => __((string) config('xiahdeh.mail.signature'))]);
    }
}
