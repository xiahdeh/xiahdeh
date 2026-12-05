<div class="stack" @if ($running) wire:poll.3s @endif>
    <x-scans::scan-header :scan="$scan" :tags="$tags ?? []" state>
        <x-slot:back>
            <x-ui::icon-button square icon="arrow-left" :label="__('My scans')" :href="route('scans.index')" wire:navigate.hover />
        </x-slot:back>
        <x-slot:actions>
            {{-- Favourite, download, history of the address, simplified view (administrators), delete. --}}
            @unless ($unavailable)
                @php $pinned = (bool) ($scan['pinned'] ?? false); $finished = ! $running && ($scan['status'] ?? null) === 'done'; @endphp
                <x-ui::icon-button square variant="star" icon="star" :solid="$pinned" :active="$pinned" :label="$pinned ? __('Remove from favourites') : __('Add to favourites')" wire:click="pin({{ $pinned ? 'false' : 'true' }})" />
                @if ($finished)
                    <x-scans::pdf-button />
                    <x-scans::analysis-switch :history="$history" :current="$scan['id']" :query="$clientView ? ['client' => 1] : []" />
                    @if ($isAdmin)
                        {{-- The simplified view: what a client sees (limited lists and the banner), to present the analysis; the icon is crossed out while it is on. --}}
                        <x-ui::icon-button square icon="presentation-chart-line" :class="$clientView ? 'icon-btn--slashed' : ''" :active="$clientView" :label="$clientView ? __('Leave the simplified view') : __('Simplified view')" :aria-pressed="$clientView ? 'true' : 'false'" wire:click="toggleClientView" />
                    @endif
                @endif
                <x-ui::icon-button square variant="danger" icon="trash" :label="__('Delete')" wire:click="delete" wire:confirm="{{ $running ? __('Stop and delete this analysis for good?') : __('Delete this analysis for good?') }}" />
            @endunless
        </x-slot:actions>
    </x-scans::scan-header>

    @if ($unavailable)
        <x-ui::alert tone="warning">{{ __('The scan engine is not available right now. Try again in a moment.') }}</x-ui::alert>
    @elseif ($running)
        <x-scans::progress :scan="$scan" :note="__('You can leave this page: the analysis continues and appears in My scans.')" />
    @elseif ($scan['status'] === 'canceled')
        <x-ui::alert tone="warning">{{ __('This analysis was canceled.') }}</x-ui::alert>
    @elseif ($scan['status'] === 'error')
        <x-ui::alert tone="error">{{ __('The analysis failed. Start it again in a moment.') }}</x-ui::alert>
    @else
        {{-- The overall quality, the progress over time and the analysis and action plan, then the sub-pillars. --}}
        <x-scans::scan-summary :scan="$scan" :report="$report" :history="$history" :chart="$chart" :current="$scan['id']" :query="$clientView ? ['client' => 1] : []" />

        <x-scans::report :scan="$scan" :report="$report" :section="$section" :tools="$tools" :selected="$selected" :filter="$filter" :device="$device" :limit="$limit" />
        @if ($limit === null)
            @if (isset($report['errors']['gemini']))
                <x-ui::alert>{{ __('The AI reading of the page failed for this scan: only the Opquast rules that can be checked without it are included.') }}</x-ui::alert>
            @endif
        @else
            <x-scans::cta />
        @endif
    @endif

    @if ($detail ?? null)
        <x-scans::rule-panel :detail="$detail" />
    @endif
</div>