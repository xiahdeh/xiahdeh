<?php

namespace Modules\Admin\Domain\Support;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;

/** The people who hear about system events (a new security advisory, the result of an update): the administrators. */
final class Administrators
{
    public function notify(Notification $notification): void
    {
        $admins = User::query()->where('role', UserRole::Admin)->where('status', '!=', MemberStatus::Suspended)->get();
        if ($admins->isNotEmpty()) {
            Notifier::send($admins, $notification);
        }
    }
}
