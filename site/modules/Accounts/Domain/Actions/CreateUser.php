<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;
use Modules\Core\Events\AdminActionPerformed;

/** An administrator creates an account: the person receives a link to choose their password (nobody ever knows it). */
final class CreateUser
{
    public function __invoke(User $admin, string $name, string $email, UserRole $role): User
    {
        $user = new User(['name' => trim($name), 'email' => mb_strtolower($email), 'password' => Str::random(40)]);
        $user->forceFill(['role' => $role, 'status' => MemberStatus::Active])->save();
        Password::sendResetLink(['email' => $user->email]);

        event(new AdminActionPerformed($admin, 'user.created', 'user', $user->id, $user->email, ['role' => $role->value]));

        return $user;
    }
}
