<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\Password;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Models\User;
use Modules\Core\Events\AdminActionPerformed;

/** Sends an active account the link to choose a new password (an administrator never sets or sees a password). */
final class SendPasswordLink
{
    public function __invoke(User $admin, User $user): void
    {
        abort_unless($user->status === MemberStatus::Active, 422);

        Password::sendResetLink(['email' => $user->email]);

        event(new AdminActionPerformed($admin, 'user.password_reset_sent', 'user', $user->id, $user->email));
    }
}
