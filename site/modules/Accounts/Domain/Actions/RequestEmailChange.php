<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Accounts\Domain\Models\EmailChange;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;
use Modules\Core\Support\Attempts;

/**
 * The sign-in e-mail never changes on a form submit alone: the password is asked again, the link goes to the NEW address
 * (proof that it is theirs), the OLD address is warned, and the link lives one hour. Asking again replaces the pending request.
 */
final class RequestEmailChange
{
    public const TTL_MINUTES = 60;

    public function __invoke(User $user, string $email, string $password): void
    {
        Attempts::checkPassword($user, $password, 'emailPassword');

        $email = Str::lower(trim($email));
        Validator::make(['newEmail' => $email], [
            'newEmail' => ['required', 'email:rfc', 'max:255', 'unique:users,email', 'not_in:'.Str::lower($user->email)],
        ], [
            'newEmail.unique' => __('This e-mail address cannot be used.'),
            'newEmail.not_in' => __('This is already your e-mail address.'),
        ])->validate();

        $token = Str::random(40);
        EmailChange::query()->updateOrCreate(['user_id' => $user->id], [
            'new_email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        AccountNotice::send($email, fn () => [
            __('Confirm your new sign-in e-mail'),
            [__('Someone asked to use this address to sign in to :app. If it was you, confirm it with the button below (the link works for one hour, while you are signed in).', ['app' => config('app.name')])],
            __('Confirm this address'),
            route('account.email.confirm', ['token' => $token]),
        ]);
        AccountNotice::send($user, fn () => [
            __('A change of your sign-in e-mail was requested'),
            [__('A change of your sign-in e-mail to :email was requested. Nothing changes until that address is confirmed. If it was not you, change your password now.', ['email' => $email])],
        ]);
    }

    public function cancel(User $user): void
    {
        EmailChange::query()->where('user_id', $user->id)->delete();
    }
}
