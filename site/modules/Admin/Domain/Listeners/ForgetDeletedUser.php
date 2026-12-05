<?php

namespace Modules\Admin\Domain\Listeners;

use Modules\Accounts\Events\UserDeleted;
use Modules\Admin\Domain\Models\AdminLog;

/** The journal keeps the names of a deleted account but no longer points at its number, which a later account may receive. */
final class ForgetDeletedUser
{
    public function handle(UserDeleted $event): void
    {
        AdminLog::query()->where('admin_id', $event->userId)->update(['admin_id' => null]);
        AdminLog::query()->where('subject_type', 'user')->where('subject_id', $event->userId)->update(['subject_id' => null]);
    }
}
