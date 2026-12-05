<?php

namespace Modules\Notifications\Http\Livewire;

use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Notifications\Http\Livewire\Concerns\ManagesNotifications;

/** The bell in the top bar: unread counter, last notifications, refreshed every 30 s while visible. */
class Bell extends Component
{
    use ManagesNotifications;

    /** Another notification component changed something: any call re-renders this one. */
    #[On('notifications-changed')]
    public function onChanged(): void {}

    public function render()
    {
        $user = auth()->user();

        return view('notifications::livewire.bell', [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->latest()->limit(6)->get(),
        ]);
    }
}
