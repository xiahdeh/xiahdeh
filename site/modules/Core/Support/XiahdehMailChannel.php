<?php

namespace Modules\Core\Support;

use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Modules\Core\Contracts\ForTheTeam;

/**
 * The "mail" channel of every notification, with one common finish so the e-mails look like one family: the same template,
 * "Hello Thomas," when the notification has no greeting of its own, a single signature (or "sent automatically" for the
 * ones written for the administrators), the preview text (the first useful sentence) and the link to the notification settings.
 */
final class XiahdehMailChannel extends MailChannel
{
    private const DEFAULT_VIEW = 'notifications::email';

    public function send($notifiable, Notification $notification)
    {
        $message = call_user_func([$notification, 'toMail'], $notifiable);   // every notification that uses the mail channel has it

        if (! $notifiable->routeNotificationFor('mail', $notification) && ! $message instanceof Mailable) {
            return null;
        }
        if ($message instanceof Mailable) {
            return $message->send($this->mailer);
        }

        $this->polish($message, $notifiable, $notification);

        return $this->mailer->mailer($message->mailer ?? null)->send(
            $this->buildView($message),
            array_merge($message->data(), $this->additionalMessageData($notification)),
            $this->messageBuilder($notifiable, $notification, $message)
        );
    }

    private function polish(MailMessage $message, object $notifiable, Notification $notification): void
    {
        if ($message->markdown === self::DEFAULT_VIEW) {
            $message->markdown = 'core::mail.notification';
        }
        if (blank($message->greeting) && filled($notifiable->name ?? null)) {
            $message->greeting = __('Hello :name,', ['name' => Str::before(trim((string) $notifiable->name), ' ')]);
        }
        $forTheTeam = $notification instanceof ForTheTeam;
        if (blank($message->salutation) && ! $forTheTeam) {
            $message->salutation = __((string) config('xiahdeh.mail.signature'));
        }

        $data = ['preheader' => $this->preheader($message)];
        if ($forTheTeam) {
            // A system e-mail to the administrators: no personal signature, a line saying the application wrote it.
            $data['automatic'] = true;
        }
        if (method_exists($notification, 'category') && method_exists($notifiable, 'wantsNotification')) {
            $data['manageUrl'] = route('notifications.preferences');
        }
        $message->viewData = [...$data, ...$message->viewData];
    }

    /** The grey line shown after the subject in the mailbox: what the message says, from its first lines. */
    private function preheader(MailMessage $message): string
    {
        $lines = collect($message->introLines)->map(fn ($line) => trim(strip_tags((string) $line)))->filter()->take(2)->implode(' ');

        return Str::limit($lines, 130, '…');
    }
}
