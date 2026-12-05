<?php

namespace Modules\Core\Support\Concerns;

use Illuminate\Notifications\Messages\MailMessage;
use Modules\Core\Contracts\ForTheTeam;

/**
 * For Notification classes: delivers through the channels the user chose for this category (app = the bell, e-mail), and
 * builds the bell entry from the mail message so a notification is written once.
 *
 *     class UpdateFinished extends Notification {
 *         use RespectsPreferences;
 *         public static function category(): string { return 'system_updates'; }
 *         public function toMail(object $notifiable): MailMessage { ... ->action('Open', $url) }
 *     }
 *
 * Account e-mails (approval, password...) do NOT use it: they are always sent.
 */
trait RespectsPreferences
{
    abstract public static function category(): string;

    abstract public function toMail(object $notifiable): MailMessage;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $channels = [];
        if ($this->wants($notifiable, 'app')) {
            $channels[] = 'database';
        }
        if ($this->wants($notifiable, 'email')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** @return array{title: string, text: string, url: ?string, category: string, team: bool} */
    public function toDatabase(object $notifiable): array
    {
        $mail = $this->toMail($notifiable);

        return [
            'category' => static::category(),
            'team' => $this instanceof ForTheTeam,
            'title' => $mail->subject,
            'text' => (string) ($mail->introLines[0] ?? ''),
            'url' => $mail->actionUrl,
        ];
    }

    private function wants(object $notifiable, string $channel): bool
    {
        return method_exists($notifiable, 'wantsNotification')
            ? $notifiable->wantsNotification(static::category(), $channel)
            : true;
    }
}
