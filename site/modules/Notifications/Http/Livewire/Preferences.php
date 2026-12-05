<?php

namespace Modules\Notifications\Http\Livewire;

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\NotificationCategories;

/** One switch per category and channel, saved as soon as it is flipped. Administrators also get the system categories. */
#[Layout('core::layouts.app')]
class Preferences extends Component
{
    /** @var array<string, array{app: bool, email: bool}> */
    public array $prefs = [];

    public function mount(NotificationCategories $categories): void
    {
        $user = auth()->user();
        foreach (array_keys($this->allowed($categories)) as $key) {
            $this->prefs[$key] = [
                'app' => $user->wantsNotification($key, 'app'),
                'email' => $user->wantsNotification($key, 'email'),
            ];
        }
    }

    public function updatedPrefs(mixed $value, string $path, NotificationCategories $categories): void
    {
        [$category, $channel] = explode('.', $path) + [1 => ''];
        if (! array_key_exists($category, $this->allowed($categories)) || ! in_array($channel, ['app', 'email'], true)) {
            return;   // unknown, or a system category and this user is not an administrator
        }

        auth()->user()->setNotificationPreference($category, $channel, (bool) $value);
        $this->dispatch('toast', message: __('Saved.'), type: 'success');
    }

    /** @return array<string, array{label: string, description: string, module: ?string, admin: bool}> */
    private function allowed(NotificationCategories $categories): array
    {
        return Gate::allows('administer') ? $categories->forUsers() + $categories->forAdministrators() : $categories->forUsers();
    }

    public function render(NotificationCategories $categories)
    {
        return view('notifications::livewire.preferences', [
            'categories' => $categories->forUsers(),
            'system' => Gate::allows('administer') ? $categories->forAdministrators() : [],
        ])->title(__('Notification settings'));
    }
}
