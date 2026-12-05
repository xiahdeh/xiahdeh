<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounts\Domain\Models\EmailChange;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;

/** The click in the message sent to the new address, by the signed-in owner of the account. The old address is told once it is done. */
final class ConfirmEmailChange
{
    /** @return bool true when the address was changed (false: unknown, expired or already taken link) */
    public function __invoke(User $user, string $token): bool
    {
        $change = EmailChange::query()->where('user_id', $user->id)->first();
        if (! $change || $change->isExpired() || ! hash_equals($change->token_hash, hash('sha256', $token))) {
            return false;
        }
        if (User::query()->where('email', $change->new_email)->where('id', '!=', $user->id)->exists()) {
            $change->delete();

            return false;
        }

        $old = $user->email;
        DB::transaction(function () use ($user, $change, $old): void {
            $user->forceFill(['email' => $change->new_email, 'remember_token' => Str::random(60)])->save();
            DB::table('password_reset_tokens')->where('email', $old)->delete();
            $change->delete();
        });

        AccountNotice::send($old, fn () => [
            __('Your sign-in e-mail was changed'),
            [__('The e-mail you use to sign in is now :email.', ['email' => $user->email])],
        ]);

        return true;
    }
}
