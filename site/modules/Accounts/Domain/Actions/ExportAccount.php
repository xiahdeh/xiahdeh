<?php

namespace Modules\Accounts\Domain\Actions;

use Modules\Accounts\Domain\Models\User;
use Modules\Core\Support\Attempts;
use Modules\Core\Support\PersonalData;

/** Everything the application knows about a member, as one JSON document: the account, and what each module holds (see PersonalData). The password is asked again. */
final class ExportAccount
{
    public function __construct(private readonly PersonalData $personalData) {}

    /** @return array<string, mixed> */
    public function __invoke(User $user, string $password): array
    {
        Attempts::checkPassword($user, $password, 'exportPassword');

        $modules = [];
        foreach ($this->personalData->export($user) as $module => $export) {
            $modules[$module] = $export['data'];
        }

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'status' => $user->status->value,
                'language' => $user->locale,
                'sign_in_code_by_email' => $user->two_factor_email,
                'created_at' => $user->created_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'notification_preferences' => $user->notification_prefs,
        ] + $modules;
    }
}
