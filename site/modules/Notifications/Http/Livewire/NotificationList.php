<?php

namespace Modules\Notifications\Http\Livewire;

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Notifications\Http\Livewire\Concerns\ManagesNotifications;

#[Layout('core::layouts.app')]
class NotificationList extends Component
{
    use ManagesNotifications;

    private const PAGE = 20;

    public int $limit = self::PAGE;

    /** "" = everything, "mine" = the personal ones, "team" = those written for the team (the team only, ADM-04). */
    public string $scope = '';

    public function setScope(string $scope): void
    {
        $this->scope = in_array($scope, ['mine', 'team'], true) ? $scope : '';
        $this->limit = self::PAGE;
    }

    public function more(): void
    {
        $this->limit += self::PAGE;
    }

    public function render()
    {
        $user = auth()->user();
        $team = Gate::allows('moderate');
        $scope = $team && in_array($this->scope, ['mine', 'team'], true) ? $this->scope : '';
        $items = $user->notifications()
            ->when($scope === 'team', fn ($q) => $q->where('data->team', true))
            ->when($scope === 'mine', fn ($q) => $q->where(fn ($w) => $w->whereNull('data->team')->orWhere('data->team', false)))
            ->latest()->limit($this->limit + 1)->get();

        return view('notifications::livewire.list', [
            'items' => $items->take($this->limit),
            'hasMore' => $items->count() > $this->limit,
            'unread' => $user->unreadNotifications()->count(),
            'team' => $team,
            'scope' => $scope,
        ])->title(__('Notifications'));
    }
}
