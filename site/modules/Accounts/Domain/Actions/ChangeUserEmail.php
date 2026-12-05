<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;
use Modules\Core\Events\AdminActionPerformed;

/**
 * An administrator changes the sign-in e-mail of an account (the person lost access to the old address). Both addresses are told,
 * so nobody is surprised, and any pending password link for the old address is cancelled. The caller has checked the new address.
 */
final class ChangeUserEmail
{
    public function __invoke(User $admin, User $user, string $email): void
    {
        $old = $user->email;
        $new = mb_strtolower(trim($email));

        DB::transaction(function () use ($user, $old, $new): void {
            $user->forceFill(['email' => $new])->save();
            DB::table('password_reset_tokens')->where('email', $old)->delete();
        });

        $lines = fn () => [__('Your sign-in e-mail was changed'), [__('An administrator changed the e-mail you use to sign in: it is now :email.', ['email' => $new])]];
        AccountNotice::send($old, $lines);
        AccountNotice::send($user, $lines);

        event(new AdminActionPerformed($admin, 'user.email_changed', 'user', $user->id, $new, ['from' => $old, 'to' => $new]));
    }
}
