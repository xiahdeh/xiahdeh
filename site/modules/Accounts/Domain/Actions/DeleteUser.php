<?php

namespace Modules\Accounts\Domain\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Events\UserDeleted;
use Modules\Accounts\Events\UserDeleting;
use Modules\Core\Events\AdminActionPerformed;
use Modules\Core\Support\PersonalData;
use Throwable;

/**
 * Deletes an account for good, by an administrator or by its own member ($actor is $user). The other modules delete what belongs to it
 * first (its analyses and schedules): if that fails the account stays. What every module holds about the person (notifications...) goes with it.
 */
final class DeleteUser
{
    public function __construct(private readonly PersonalData $personalData) {}

    /** @return bool false when what belongs to the account could not be deleted (the account was kept) */
    public function __invoke(User $actor, User $user): bool
    {
        try {
            event(new UserDeleting($user->id));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        event(new AdminActionPerformed($actor, $actor->is($user) ? 'user.deleted_self' : 'user.deleted', 'user', $user->id, $user->email));
        $id = $user->id;
        DB::transaction(function () use ($user): void {
            $this->personalData->erase($user);
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();
        });
        event(new UserDeleted($id));

        return true;
    }
}
