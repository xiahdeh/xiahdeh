<?php

namespace Modules\Accounts\Domain\Support;

use Closure;
use Illuminate\Support\Facades\Mail;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Mail\NoticeMail;

/** The short e-mails sent to a person about their own account (approval, suspension...): always sent, in their language. */
final class AccountNotice
{
    /**
     * @param  Closure(): array{0: string, 1: list<string>, 2?: ?string, 3?: ?string}  $build  title, plain lines, button label, button address:
     *                                                                                         called in the language of the person, so every text is written in it
     */
    public static function send(User|string $to, Closure $build): void
    {
        self::sendTo($to instanceof User ? $to->email : $to, $to instanceof User ? $to->preferredLocale() : null, $build);
    }

    /** Same, for an address and a language kept aside (the account they belonged to may already be gone). Without a language: the current one. */
    public static function sendTo(string $address, ?string $locale, Closure $build): void
    {
        $previous = app()->getLocale();
        $locale ??= $previous;

        app()->setLocale($locale);
        try {
            [$title, $lines, $label, $url] = $build() + [2 => null, 3 => null];
            $mail = new NoticeMail($title, $lines, $label, $url);
        } finally {
            app()->setLocale($previous);
        }

        Mail::to($address)->locale($locale)->send($mail);
    }

    /**
     * The optional reason an administrator gave, as a line for the e-mail ("Reason: ..."), or nothing.
     *
     * @return list<string>
     */
    public static function reasonLine(?string $reason): array
    {
        $reason = trim((string) $reason);

        return $reason === '' ? [] : [__('Reason: :reason', ['reason' => $reason])];
    }
}
