<?php

namespace Modules\Accounts\Domain\Actions;

use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;
use Modules\Core\Events\AdminActionPerformed;

/** Makes an account an administrator, or a plain user again. */
final class ChangeUserRole
{
    public function __invoke(User $admin, User $user): UserRole
    {
        $role = $user->isAdministrator() ? UserRole::Member : UserRole::Admin;
        $from = $user->role;
        $user->forceFill(['role' => $role])->save();

        event(new AdminActionPerformed($admin, 'user.role', 'user', $user->id, $user->email, ['changes' => ['role' => [$from->value, $role->value]]]));

        return $role;
    }
}
