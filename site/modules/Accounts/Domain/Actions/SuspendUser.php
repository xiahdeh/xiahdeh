<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;
use Modules\Core\Events\AdminActionPerformed;

/** Suspends an active account (it is signed out at once) or reactivates a suspended one; the person is told, with the reason when one is given. */
final class SuspendUser
{
    public function __invoke(User $admin, User $user, ?string $reason = null): MemberStatus
    {
        abort_unless(in_array($user->status, [MemberStatus::Active, MemberStatus::Suspended], true), 422);

        $suspend = $user->status === MemberStatus::Active;
        $status = $suspend ? MemberStatus::Suspended : MemberStatus::Active;
        $user->forceFill(['status' => $status])->save();

        if ($suspend) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AccountNotice::send($user, fn () => [
                __('Your account is suspended'),
                [__('You cannot sign in until an administrator reactivates your account.'), ...AccountNotice::reasonLine($reason)],
            ]);
        } else {
            AccountNotice::send($user, fn () => [
                __('Your account is active again'),
                [__('You can sign in again.')],
                __('Sign in'),
                route('login'),
            ]);
        }

        event(new AdminActionPerformed($admin, 'user.'.$status->value, 'user', $user->id, $user->email, $suspend ? array_filter(['reason' => trim((string) $reason)]) : []));

        return $status;
    }
}
