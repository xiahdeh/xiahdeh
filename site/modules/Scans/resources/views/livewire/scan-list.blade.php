@php
    use Illuminate\Support\Carbon;
    use Modules\Core\Support\Format;
    use Modules\Scans\Http\Livewire\ScanList;

    $tabLabels = ['all' => __('All'), 'active' => __('In progress'), 'done' => __('Done'), 'error' => __('Failed'), 'canceled' => __('Canceled'), 'pinned' => __('Pinned'), 'scheduled' => __('Scheduled')];
    $originLabels = ['users' => __('Users'), 'public' => __('Visitors'), 'api' => __('API')];
    $selectedCount = count($selected);
@endphp
<div class="stack" @if ($active) wire:poll.5s @endif>
    <div class="page__head">
        <div class="page__title">
            <h1>{{ $scope === 'all' ? __('All scans') : __('My scans') }}</h1>
            <p class="page__subtitle">{{ $scope === 'all' ? __('Every analysis: users, visitors and API.') : __('The analyses you started, newest first.') }}</p>
        </div>
        <x-ui::button icon="plus" :href="route('scans.create')" wire:navigate.hover>{{ __('New scan') }}</x-ui::button>
    </div>

    <nav class="segmented segmented--tabs" aria-label="{{ __('Filter by state') }}">
        @foreach ($tabLabels as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')" @class(['is-active' => $tab === $key]) @if ($tab === $key) aria-current="true" @endif>{{ $label }}</button>
        @endforeach
    </nav>

    <div class="scans__filters">
        <div class="input-group scans__search">
            <x-ui::icon name="magnifying-glass" />
            <input class="input" type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('Site or e-mail…') }}" aria-label="{{ __('Search an analysis') }}" maxlength="100">
        </div>
        @if ($scope === 'all')
            <select class="select" wire:model.live="origin" aria-label="{{ __('Origin') }}">
                <option value="">{{ __('All') }}</option>
                @foreach ($originLabels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
            <select class="select" wire:model.live="addUser" aria-label="{{ __('Add a user to the filter') }}">
                <option value="">{{ __('Filter by user…') }}</option>
                @foreach ($accounts as $account)
                    @unless (in_array((int) $account->id, $users, true))<option value="{{ $account->id }}">{{ $account->name }}</option>@endunless
                @endforeach
            </select>
        @endif
    </div>

    @if ($users !== [])
        <ul class="scans__tags" aria-label="{{ __('Users in the filter') }}">
            @foreach ($users as $id)
                @php $name = $accounts->firstWhere('id', $id)?->name ?? '#'.$id; @endphp
                <li class="scans__chip">
                    <x-ui::icon name="user" />
                    <span>{{ $name }}</span>
                    <button type="button" class="scans__chip-remove" wire:click="removeUser({{ $id }})" aria-label="{{ __('Remove :name from the filter', ['name' => $name]) }}"><x-ui::icon name="x-mark" /></button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($unavailable)
        <x-ui::alert tone="warning">{{ __('The scan engine is not available right now. Try again in a moment.') }}</x-ui::alert>
    @endif

    @if ($selectedCount > 0)
        <div class="scans__bulk" role="region" aria-label="{{ __('Actions on the selection') }}">
            <strong role="status">{{ __(':count selected', ['count' => $selectedCount]) }}</strong>
            @if ($total > count($items) && $selectedCount < min($total, $maxBulk))
                <button type="button" class="link-button" wire:click="selectEveryResult">{{ trans_choice('Select all :count result|Select all :count results', min($total, $maxBulk)) }}</button>
            @endif
            <button type="button" class="link-button" wire:click="clearSelection">{{ __('Clear the selection') }}</button>
            <div class="scans__bulk-actions">
                <x-ui::button size="sm" icon="scale" wire:click="compare" :disabled="$selectedCount < 2 || $selectedCount > ScanList::MAX_COMPARED">{{ __('Compare') }}</x-ui::button>
                <x-ui::button size="sm" variant="outline" icon="star" wire:click="pinSelected(true)" target="pinSelected">{{ __('Pin') }}</x-ui::button>
                <x-ui::button size="sm" variant="outline" icon="star" wire:click="pinSelected(false)" target="pinSelected">{{ __('Unpin') }}</x-ui::button>
                <x-ui::button size="sm" variant="danger" icon="stop-circle" wire:click="cancelSelected" wire:confirm="{{ __('Stop the selected analyses that are waiting or running?') }}" target="cancelSelected">{{ __('Stop') }}</x-ui::button>
                <x-ui::button size="sm" variant="danger" icon="trash" wire:click="deleteSelected" wire:confirm="{{ __('Delete the selected analyses for good?') }}" target="deleteSelected">{{ __('Delete') }}</x-ui::button>
            </div>
        </div>
    @endif
    <x-ui::card>
        @if ($items !== [])
            <label class="scans__selectall">
                <input type="checkbox" class="scans__check" wire:click="togglePage" @checked($allOnPage)>
                <span>{{ __('Select all the analyses of this page') }}</span>
            </label>
        @endif
        @forelse ($items as $scan)
            @php
                $running = in_array($scan['status'], ['queued', 'running'], true);
                $pinned = (bool) ($scan['pinned'] ?? false);
            @endphp
            <div class="scans__item" wire:key="scan-{{ $scan['id'] }}">
                <input type="checkbox" class="scans__check" value="{{ $scan['id'] }}" wire:model.live="selected" aria-label="{{ __('Select :site', ['site' => $scan['host']]) }}">
                <a class="scans__row-link" href="{{ route('scans.show', ['id' => $scan['id']]) }}" wire:navigate.hover>
                    <x-scans::grade :score="$scan['scores']['quality'] ?? null" size="sm" />
                    <span class="scans__row-main">
                        <strong>{{ $scan['host'] }}</strong>
                        <x-scans::scan-tags :tags="\Modules\Scans\Domain\Support\ScanTags::for($scan, true, $names[$scan['owner'] ?? ''] ?? null)" />
                    </span>
                </a>
                <span class="scans__row-state">
                    @if ($pinned)<x-ui::icon name="star" solid class="scans__pin" /><span class="sr-only">{{ __('Pinned') }}</span>@endif
                    <span @class(['chip', 'chip--green' => $scan['status'] === 'done', 'chip--red' => $scan['status'] === 'error', 'chip--primary' => $running])>
                        {{ match ($scan['status']) { 'queued' => __('Queued'), 'running' => __('Running').' '.(int) ($scan['progress'] ?? 0).' %', 'done' => __('Done'), 'canceled' => __('Canceled'), default => __('Failed') } }}
                    </span>
                </span>
                <span class="scans__row-actions">
                    <x-ui::icon-button icon="star" :solid="$pinned" :active="$pinned" :label="$pinned ? __('Unpin') : __('Pin')" wire:click="pin('{{ $scan['id'] }}', {{ $pinned ? 'false' : 'true' }})" />
                    @if ($running)
                        <x-ui::icon-button icon="stop-circle" :label="__('Stop')" wire:click="cancel('{{ $scan['id'] }}')" wire:confirm="{{ __('Stop this analysis?') }}" />
                    @endif
                    <x-ui::icon-button icon="trash" :label="__('Delete')" wire:click="delete('{{ $scan['id'] }}')" wire:confirm="{{ __('Delete this analysis for good?') }}" />
                </span>
            </div>
        @empty
            @unless ($unavailable)
                <x-ui::empty :title="$search !== '' || $tab !== 'all' || $origin !== '' ? __('No analysis matches') : __('No scan yet')" :text="$search !== '' || $tab !== 'all' || $origin !== '' ? __('Change the filters to see more.') : __('Start your first analysis.')" />
            @endunless
        @endforelse
    </x-ui::card>

    <x-ui::pager :page="$page" :per-page="$perPage" :total="$total" />
</div>
