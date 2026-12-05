<?php

namespace Modules\Notifications\Http\Livewire;

use Livewire\Attributes\On;
use Livewire\Component;

/** The unread notifications counter next to "Notifications" in the side menu. */
class UnreadCount extends Component
{
    #[On('notifications-changed')]
    public function onChanged(): void {}

    public function render()
    {
        return view('notifications::livewire.unread-count', ['unread' => auth()->user()->unreadNotifications()->count()]);
    }
}
