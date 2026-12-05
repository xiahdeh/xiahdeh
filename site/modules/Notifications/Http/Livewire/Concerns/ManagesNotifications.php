<?php

namespace Modules\Notifications\Http\Livewire\Concerns;

use Modules\Notifications\Domain\Actions\OpenNotification;

/**
 * What a user can do with their notifications, from the bell and from the full page. Always scoped to them.
 * Every change nudges the other counters of the page (menu badge, bell) with the "notifications-changed" event.
 */
trait ManagesNotifications
{
    public function open(string $id, OpenNotification $open)
    {
        return $this->redirect($open(auth()->user(), $id), navigate: true);
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('notifications-changed');
    }

    public function markAllUnread(): void
    {
        auth()->user()->readNotifications()->update(['read_at' => null]);
        $this->dispatch('notifications-changed');
    }

    /** Flips one notification between read and unread. */
    public function toggle(string $id): void
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->unread() ? $notification->markAsRead() : $notification->markAsUnread();
        $this->dispatch('notifications-changed');
    }

    public function delete(string $id): void
    {
        auth()->user()->notifications()->findOrFail($id)->delete();
        $this->dispatch('notifications-changed');
    }

    public function deleteAll(): void
    {
        auth()->user()->notifications()->delete();
        $this->dispatch('notifications-changed');
    }
}
