<?php

namespace Modules\Notifications\Domain\Actions;

use Illuminate\Notifications\DatabaseNotification;
use Modules\Accounts\Domain\Models\User;

/** Marks a notification read and returns where to go: only internal addresses are ever followed. */
final class OpenNotification
{
    public function __invoke(User $user, string $id): string
    {
        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return is_string($url) && $this->isInternal($url) ? $url : route('notifications.index');
    }

    private function isInternal(string $url): bool
    {
        // Browsers read "/\host" like "//host" (another site): a backslash is never internal.
        if (str_contains($url, '\\')) {
            return false;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        return str_starts_with($url, rtrim(url('/'), '/').'/');
    }
}
