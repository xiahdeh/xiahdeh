@php use Modules\Admin\Domain\Support\JournalSentence; @endphp
<div class="stack">
    <x-ui::section :title="__('Administration')" :subtitle="__('Everything sensitive done from the Administration.')" group="admin" />

    <div class="input-group admin__search">
        <x-ui::icon name="magnifying-glass" />
        <input class="input" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search the journal…') }}" aria-label="{{ __('Search the journal') }}">
    </div>

    <x-ui::card data-live="journal">
        @forelse ($logs as $log)
            <div class="journal__row" wire:key="log-{{ $log->id }}">
                <div class="admin__main">
                    <strong>{{ JournalSentence::for($log) }}</strong>
                    @if (($more = JournalSentence::details($log)) !== '')<span class="muted small">{{ $more }}</span>@endif
                </div>
                <div class="muted small">{{ $log->ip }} · <time datetime="{{ $log->created_at->toIso8601String() }}">{{ \Modules\Core\Support\Format::dateTime($log->created_at) }}</time></div>
            </div>
        @empty
            <x-ui::empty :title="__('Nothing in the journal yet')" />
        @endforelse
    </x-ui::card>

    <x-ui::pager :page="$page" :per-page="$perPage" :total="$total" />
</div>