<?php

namespace Modules\Admin\Domain\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Core\Contracts\ForTheTeam;
use Modules\Core\Support\Concerns\RespectsPreferences;

/** To the administrators (bell and/or e-mail, as each chose in Settings > Notifications): a security advisory now applies to a package this installation runs. */
class SecurityAdvisoryFound extends Notification implements ForTheTeam
{
    use RespectsPreferences;

    /** @param list<array{id: string, package: string, installed: string, title: string, cve: ?string, link: ?string}> $advisories */
    public function __construct(public readonly array $advisories) {}

    public static function category(): string
    {
        return 'system_security';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->advisories);
        $message = (new MailMessage)
            ->subject(trans_choice(':count new security advisory on your installation|:count new security advisories on your installation', $count))
            ->line(__('A security advisory was published for a package this installation runs. Nothing is changed automatically: publish a new release with the package updated (see the upgrade guide), then install it from Administration > System.'));
        foreach (array_slice($this->advisories, 0, 10) as $advisory) {
            $message->line($advisory['package'].' '.$advisory['installed'].': '.$advisory['title'].($advisory['cve'] ? ' ('.$advisory['cve'].')' : ''));
        }

        return $message->action(__('Open the System page'), route('admin.system'));
    }
}
