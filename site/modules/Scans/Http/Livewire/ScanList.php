<?php

namespace Modules\Scans\Http\Livewire;

use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Accounts\Domain\Models\User;
use Modules\Core\Support\Concerns\Paginates;
use Modules\Scans\Domain\Actions\ManageScans;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ScanAccess;

/**
 * The scans, newest first: "My scans" (the ones this user started) or, for administrators, "All scans" (visitors,
 * partners calling the API, schedules, bulk imports). Tabs filter by state; rows can be selected to compare (up to 3),
 * stop, delete or pin. Polls only while something in view is waiting or running.
 */
#[Layout('core::layouts.app')]
class ScanList extends Component
{
    use Paginates;

    public const MAX_COMPARED = 3;

    public const TABS = ['all', 'active', 'done', 'error', 'canceled', 'pinned', 'scheduled'];

    /** Who an analysis is for: the site's accounts, visitors of the public form, partners calling the API. */
    public const ORIGINS = ['users', 'public', 'api'];

    /** At most this many accounts in the filter. */
    public const MAX_USERS = 20;

    #[Locked]
    public string $scope = 'mine';

    #[Url(as: 'statut', except: 'all')]
    public string $tab = 'all';

    #[Url(as: 'origine', except: '')]
    public string $origin = '';

    /** @var list<int> the accounts whose analyses are shown (administrators, all scans) */
    #[Url(as: 'utilisateurs')]
    public array $users = [];

    /** The account being added to the filter (a list in the page: choosing one adds it). */
    public string $addUser = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var array<int, mixed> ticked rows: the browser sends it, so nothing is trusted about its content */
    public array $selected = [];

    public function mount(string $scope = 'mine'): void
    {
        abort_if($scope === 'all' && ! ScanAccess::isAdministrator(), 403);
        $this->scope = $scope === 'all' ? 'all' : 'mine';
        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'all';
        $this->origin = $this->scope === 'all' && in_array($this->origin, self::ORIGINS, true) ? $this->origin : '';
        $this->users = $this->scope === 'all' ? $this->existingUsers($this->users) : [];
        $this->origin = $this->users !== [] ? 'users' : $this->origin;
        $this->normalizePaging();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'all';
        $this->resetView();
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr(trim($this->search), 0, 100);
        $this->resetView();
    }

    public function updatedOrigin(): void
    {
        $this->origin = in_array($this->origin, self::ORIGINS, true) ? $this->origin : '';
        if ($this->origin !== 'users') {
            $this->users = [];
        }
        $this->resetView();
    }

    /** Adds the account chosen in the list to the filter (the filter then looks at the accounts' analyses only). */
    public function updatedAddUser(): void
    {
        $this->users = $this->existingUsers([...$this->users, $this->addUser]);
        $this->addUser = '';
        $this->origin = $this->users !== [] ? 'users' : $this->origin;
        $this->resetView();
    }

    public function removeUser(int $id): void
    {
        $this->users = array_values(array_diff($this->users, [$id]));
        $this->resetView();
    }

    /**
     * The ids that are accounts of this site (the browser sends whatever it likes), without duplicates, in the order given.
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function existingUsers(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, fn ($id) => is_scalar($id) && ctype_digit((string) $id)))));
        $known = $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_slice(array_values(array_intersect($ids, $known)), 0, self::MAX_USERS);
    }

    protected function pagingChanged(): void
    {
        $this->selected = [];
    }

    private function resetView(): void
    {
        $this->page = 1;
        $this->selected = [];
    }

    public function cancel(ManageScans $scans, string $id): void
    {
        $this->run(fn () => $scans->cancel($id), __('The analysis was stopped.'), __('This analysis is already over.'));
    }

    public function delete(ManageScans $scans, string $id): void
    {
        $this->run(fn () => $scans->delete($id), __('The analysis was deleted.'), __('This analysis no longer exists.'));
        $this->selected = array_values(array_diff($this->selected, [$id]));
    }

    public function pin(ManageScans $scans, string $id, bool $pinned): void
    {
        $this->run(fn () => $scans->pin($id, $pinned), $pinned ? __('Added to favourites.') : __('Removed from favourites.'), __('This analysis no longer exists.'));
    }

    public function cancelSelected(ManageScans $scans): void
    {
        $ids = $this->selectedIds();
        $done = $this->run(fn () => $scans->many('cancel', $ids), null, null);
        if ($done !== null) {
            $this->toast(trans_choice(':count analysis stopped.|:count analyses stopped.', $done), $done > 0 ? 'success' : 'warning');
        }
        $this->selected = [];
    }

    public function deleteSelected(ManageScans $scans): void
    {
        $ids = $this->selectedIds();
        $done = $this->run(fn () => $scans->many('delete', $ids), null, null);
        if ($done !== null) {
            $this->toast(trans_choice(':count analysis deleted.|:count analyses deleted.', $done), $done > 0 ? 'success' : 'warning');
        }
        $this->selected = [];
    }

    public function pinSelected(ManageScans $scans, bool $pinned): void
    {
        $ids = $this->selectedIds();
        $done = $this->run(fn () => $scans->many($pinned ? 'pin' : 'unpin', $ids), null, null);
        if ($done !== null) {
            $this->toast(trans_choice($pinned ? ':count analysis added to favourites.|:count analyses added to favourites.' : ':count analysis removed from favourites.|:count analyses removed from favourites.', $done), $done > 0 ? 'success' : 'warning');
        }
    }

    /** Ticks (or unticks) every row of the page being shown. */
    public function togglePage(Engine $engine): void
    {
        $ids = array_column($this->fetchPage($engine)['items'], 'id');
        $this->selected = $ids !== [] && array_diff($ids, $this->selected) === []
            ? array_values(array_diff($this->selected, $ids))
            : array_values(array_unique([...$this->selected, ...$ids]));
    }

    /** Ticks every result of the current filters, over all pages, up to what one action may handle. */
    public function selectEveryResult(Engine $engine): void
    {
        $ids = [];
        try {
            for ($offset = 0; count($ids) < ManageScans::MAX_BULK; $offset += 100) {
                $items = $engine->scans($this->filters($engine), 100, $offset)['items'];
                if ($items === []) {
                    break;
                }
                array_push($ids, ...array_column($items, 'id'));
            }
        } catch (EngineException $e) {
            report($e);
            $this->toast(__('The scan engine is not available right now. Try again in a moment.'), 'error');

            return;
        }
        $this->selected = array_slice($ids, 0, ManageScans::MAX_BULK);
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function compare()
    {
        $ids = $this->selectedIds();
        if (count($ids) < 2 || count($ids) > self::MAX_COMPARED) {
            $this->toast(__('Select 2 or 3 analyses to compare.'), 'warning');

            return null;
        }

        return $this->redirectRoute('scans.compare', ['ids' => implode(',', $ids)], navigate: true);
    }

    /** @return list<string> the selected ids, well-formed and unique (the engine and {@see ScanAccess} still decide what is allowed) */
    private function selectedIds(): array
    {
        return array_values(array_unique(array_filter($this->selected, fn ($id) => is_string($id) && preg_match('/^[0-9a-f]{32}$/', $id) === 1)));
    }

    /** Runs an engine action and reports its outcome; a failure of the engine itself becomes a warning. */
    private function run(callable $action, ?string $success, ?string $failure): mixed
    {
        try {
            $result = $action();
        } catch (EngineException $e) {
            report($e);
            $this->toast(__('The scan engine is not available right now. Try again in a moment.'), 'error');

            return null;
        }
        if ($success !== null) {
            $this->toast($result ? $success : $failure, $result ? 'success' : 'warning');
        }

        return $result;
    }

    private function toast(string $message, string $type): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }

    /**
     * What the engine is asked for, from the tab, origin, accounts and search. The accounts' analyses are the ones made
     * through the site's own engine client, the API's are all the others except visitors'.
     *
     * @return array<string, mixed>
     */
    private function filters(Engine $engine): array
    {
        $siteClient = in_array($this->origin, ['users', 'api'], true) ? Cache::remember('engine.site-client-id', 3600, fn () => $engine->me()['id'] ?? throw EngineException::unavailable('the engine does not say which client this key is')) : null;

        return array_filter([
            'owner' => $this->scope === 'mine' ? ScanAccess::owner() : ($this->users !== [] ? implode(',', $this->users) : null),
            'status' => match ($this->tab) {
                'active' => 'queued,running',
                'done', 'error', 'canceled' => $this->tab,
                default => null,
            },
            'pinned' => $this->tab === 'pinned',
            'kind' => $this->tab === 'scheduled' ? 'schedule' : match ($this->origin) {
                'public' => 'public',
                'api' => 'manual,schedule,bulk',
                default => null,
            },
            'client' => $this->origin === 'users' ? $siteClient : null,
            'not_client' => $this->origin === 'api' ? $siteClient : null,
            'q' => $this->search ?: null,
            'q_owner' => $this->matchingOwners(),
        ], fn ($value) => $value !== null && $value !== false);
    }

    /** Accounts whose name or e-mail contains the search text (administrators, all analyses): their analyses answer the search too. */
    private function matchingOwners(): ?string
    {
        if ($this->scope !== 'all' || $this->search === '') {
            return null;
        }
        $needle = mb_strtolower($this->search);
        $ids = User::query()->whereRaw('instr(lower(name), ?) > 0', [$needle])->orWhereRaw('instr(lower(email), ?) > 0', [$needle])->limit(50)->pluck('id');

        return $ids->isEmpty() ? null : $ids->implode(',');
    }

    /**
     * Names of the accounts that own the rows (id => name): the tag says who asked for the analysis.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<int|string, string>
     */
    private function ownerNames(array $items): array
    {
        $ids = array_values(array_unique(array_filter(array_column($items, 'owner'), fn ($id) => ctype_digit((string) $id))));

        return $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /** @return array{total: int, items: list<array<string, mixed>>} */
    private function fetchPage(Engine $engine): array
    {
        return $engine->scans($this->filters($engine), $this->perPage, ($this->page - 1) * $this->perPage);
    }

    public function render(Engine $engine)
    {
        $items = [];
        $total = 0;
        $unavailable = false;
        try {
            $result = $this->fetchPage($engine);
            $total = (int) $result['total'];
            if ($result['items'] === [] && $this->page > 1) {
                $this->clampPage($total);
                $result = $this->fetchPage($engine);
            }
            $items = $result['items'];
        } catch (EngineException $e) {
            report($e);
            $unavailable = true;
        }

        return view('scans::livewire.scan-list', [
            'items' => $items,
            'total' => $total,
            'unavailable' => $unavailable,
            'active' => collect($items)->contains(fn (array $scan) => in_array($scan['status'], ['queued', 'running'], true)),
            'names' => $this->ownerNames($items),
            'accounts' => $this->scope === 'all' ? User::query()->orderBy('name')->get(['id', 'name', 'email']) : collect(),
            'allOnPage' => $items !== [] && array_diff(array_column($items, 'id'), $this->selected) === [],
            'maxBulk' => ManageScans::MAX_BULK,
            'isAdmin' => ScanAccess::isAdministrator(),
        ])->title($this->scope === 'all' ? __('All scans') : __('My scans'));
    }
}
