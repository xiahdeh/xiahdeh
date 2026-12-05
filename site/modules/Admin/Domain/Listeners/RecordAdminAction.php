<?php

namespace Modules\Admin\Domain\Listeners;

use Modules\Admin\Domain\Models\AdminLog;
use Modules\Core\Events\AdminActionPerformed;

/** Writes one line in the journal for each sensitive action. Passwords and secrets are never part of `details`. */
final class RecordAdminAction
{
    public function __invoke(AdminActionPerformed $event): void
    {
        $admin = $event->admin;

        AdminLog::query()->create([
            'admin_id' => $admin->getAuthIdentifier(),
            'admin_label' => $admin->name ?? null,
            'action' => $event->action,
            'subject_type' => $event->subjectType,
            'subject_id' => $event->subjectId,
            'subject_label' => $event->subjectLabel,
            'details' => $event->details === [] ? null : $event->details,
            'ip' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
