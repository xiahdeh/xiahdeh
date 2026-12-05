<?php

namespace Modules\Scans\Domain\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Core\Support\Concerns\RespectsPreferences;

/**
 * The bell entry of an analysis a user asked for (one-shot or scheduled) that is finished, or definitively failed.
 * The report e-mail itself is sent by the webhook to the recipients of the analysis, the user's own address included: the
 * "E-mail" choice of this category decides whether that address receives it (see EngineWebhookController).
 */
class AnalysisFinished extends Notification
{
    use RespectsPreferences;

    public function __construct(public readonly string $host, public readonly bool $failed, public readonly string $url) {}

    public static function category(): string
    {
        return 'analysis_finished';
    }

    /** @return list<string> the bell only */
    public function via(object $notifiable): array
    {
        return $this->wants($notifiable, 'app') ? ['database'] : [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->failed ? __('The analysis of :host could not be completed', ['host' => $this->host]) : __('The analysis of :host is ready', ['host' => $this->host]))
            ->line($this->failed ? __('You can start it again.') : __('Open the report to see the result.'))
            ->action($this->failed ? __('Start a new analysis') : __('See the full report'), $this->url);
    }
}
