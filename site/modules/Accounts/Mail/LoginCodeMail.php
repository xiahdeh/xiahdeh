<?php

namespace Modules\Accounts\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The code of the second sign-in step. */
class LoginCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your sign-in code: :code', ['code' => $this->code]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'accounts::mail.login-code', text: 'accounts::mail.login-code-text', with: ['preheader' => __('Enter this code to finish signing in:').' '.$this->code]);
    }
}
