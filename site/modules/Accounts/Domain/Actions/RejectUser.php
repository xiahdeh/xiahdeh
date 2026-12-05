<?php

namespace Modules\Accounts\Domain\Actions;

use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;
use Modules\Core\Events\AdminActionPerformed;

/** Refuses an account request; the person is told, with the reason when one is given. */
final class RejectUser
{
    public function __invoke(User $admin, User $user, ?string $reason = null): void
    {
        abort_unless($user->status === MemberStatus::Pending, 422);

        $user->forceFill(['status' => MemberStatus::Rejected])->save();
        AccountNotice::send($user, fn () => [
            __('Your account request was refused'),
            [__('We could not approve your request for an account.'), ...AccountNotice::reasonLine($reason)],
        ]);

        event(new AdminActionPerformed($admin, 'user.rejected', 'user', $user->id, $user->email, array_filter(['reason' => trim((string) $reason)])));
    }
}
