<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Validation\ValidationException;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\AccountNotice;
use Modules\Core\Support\Attempts;

/**
 * A member deletes their own account: the password is asked again, the last administrator cannot leave, and the person is told once
 * everything is gone (the analyses and schedules go first, as for an administrator's deletion: if that fails the account stays).
 */
final class DeleteAccount
{
    public function __construct(private readonly DeleteUser $deleteUser) {}

    /** @throws ValidationException */
    public function __invoke(User $user, string $password): void
    {
        Attempts::checkPassword($user, $password, 'deletePassword');

        if ($user->isAdministrator() && User::query()->where('role', UserRole::Admin)->count() <= 1) {
            throw ValidationException::withMessages(['deletePassword' => __('The last administrator cannot be deleted.')]);
        }

        $address = $user->email;
        $locale = $user->preferredLocale();
        $name = $user->name;

        if (! ($this->deleteUser)($user, $user)) {
            throw ValidationException::withMessages(['deletePassword' => __('Your analyses could not be deleted right now, so your account was kept. Try again in a moment.')]);
        }

        AccountNotice::sendTo($address, $locale, fn () => [
            __('Your account has been deleted'),
            [__('Hello :name, your account, your analyses and your schedules were deleted, as you asked. Nothing more is kept.', ['name' => $name])],
        ]);
    }
}
