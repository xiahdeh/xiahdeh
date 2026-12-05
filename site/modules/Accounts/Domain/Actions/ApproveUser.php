<?php

namespace Modules\Accounts\Domain\Actions;

use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;
use Modules\Core\Events\AdminActionPerformed;

/** Approves an account that asked to be created (or one that was refused): it can sign in from now on, and its owner is told. */
final class ApproveUser
{
    public function __invoke(User $admin, User $user): void
    {
        abort_unless(in_array($user->status, [MemberStatus::Pending, MemberStatus::Rejected], true), 422);

        $user->forceFill(['status' => MemberStatus::Active])->save();
        AccountNotice::send($user, fn () => [
            __('Your account is approved'),
            [__('You can now sign in to reach your scans and reports.')],
            __('Sign in'),
            route('login'),
        ]);

        event(new AdminActionPerformed($admin, 'user.approved', 'user', $user->id, $user->email));
    }
}
