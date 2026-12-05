<?php

namespace Modules\Notifications\Domain\Support;

use Modules\Accounts\Domain\Models\User;

final class NotificationsPersonalData
{
    /** @return array{data: array<string, mixed>} */
    public static function export(User $user): array
    {
        return ['data' => ['notifications' => $user->notifications()->get()->map(fn ($n) => ['at' => $n->getAttribute('created_at')?->toIso8601String(), 'read' => $n->getAttribute('read_at') !== null] + (array) $n->getAttribute('data'))->all()]];
    }

    public static function erase(User $user): void
    {
        $user->notifications()->delete();
    }
}
