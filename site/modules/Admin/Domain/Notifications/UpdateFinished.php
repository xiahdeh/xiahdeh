<?php

namespace Modules\Admin\Domain\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Core\Contracts\ForTheTeam;
use Modules\Core\Support\Concerns\RespectsPreferences;

/** To the administrators (bell and/or e-mail, as each chose in Settings > Notifications): how an update ended (installed, put back, or failed). */
class UpdateFinished extends Notification implements ForTheTeam
{
    use RespectsPreferences;

    /** @param 'done'|'rolled_back'|'failed' $outcome */
    public function __construct(
        public readonly string $outcome,
        public readonly ?string $fromId,
        public readonly ?string $toId,
        public readonly ?string $error,
    ) {}

    public static function category(): string
    {
        return 'system_updates';
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The same shape as every other e-mail of the application: subject, greeting (added by the mail channel), lines, one button.
        $message = (new MailMessage)->subject(match ($this->outcome) {
            'done' => __('Update installed: :id', ['id' => (string) $this->toId]),
            'rolled_back' => __('Update cancelled: the previous release was put back'),
            default => __('Update failed'),
        });
        $message->line(match ($this->outcome) {
            'done' => __('Release :to is now installed (it replaced :from).', ['to' => (string) $this->toId, 'from' => (string) $this->fromId]),
            'rolled_back' => __('The update to :to could not be completed and the previous release :from is back in place. The database keeps any migration that had already run.', ['to' => (string) $this->toId, 'from' => (string) $this->fromId]),
            default => __('The update to :to failed and the site may need attention.', ['to' => (string) $this->toId]),
        });
        if ($this->error !== null) {
            $message->line(__('Reason: :reason', ['reason' => $this->error]));
        }

        return $message->action(__('Open the System page'), route('admin.system'));
    }
}
