<div class="stack" @if ($running) wire:poll.3s @endif>
    <x-scans::scan-header :scan="$scan" :tags="$tags ?? []">
        <x-slot:actions>
            {{-- Left to right: back, favourite, download, history of the address, delete. --}}
            <x-ui::icon-button square icon="arrow-left" :label="__('My scans')" :href="route('scans.index')" wire:navigate.hover />
            @unless ($unavailable)
                @php $pinned = (bool) ($scan['pinned'] ?? false); $finished = ! $running && ($scan['status'] ?? null) === 'done'; @endphp
                <x-ui::icon-button square variant="star" icon="star" :solid="$pinned" :active="$pinned" :label="$pinned ? __('Remove from favourites') : __('Add to favourites')" wire:click="pin({{ $pinned ? 'false' : 'true' }})" />
                @if ($finished)
                    <x-scans::pdf-button />
                    <x-scans::analysis-switch :history="$history" :current="$scan['id']" :query="$complete ? ['vue' => 'complete'] : []" />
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
        {{-- Whatever the report below: the overall quality, the progress over time and the written analysis. --}}
        <x-scans::scan-summary :scan="$scan" :report="$report" :history="$history" :chart="$chart" :current="$scan['id']" :query="$complete ? ['vue' => 'complete'] : []" />

        @if ($isAdmin)
            <nav class="segmented segmented--tabs" aria-label="{{ __('Report') }}">
                <button type="button" @class(['is-active' => ! $complete]) wire:click="setView('simple')">{{ __('Simple report') }}</button>
                <button type="button" @class(['is-active' => $complete]) wire:click="setView('complete')">{{ __('Full report') }}</button>
            </nav>
        @endif

        @if ($complete)
            <x-scans::full-report :scan="$scan" :report="$report" :section="$section" :tools="$tools" :selected="$selected" :filter="$filter" :device="$device" />
            @if (isset($report['errors']['browser']))
                <x-ui::alert>{{ __('The page measurements (EcoIndex, accessibility) could not be made for this scan.') }}</x-ui::alert>
            @endif
            @if (isset($report['errors']['page']))
                <x-ui::alert>{{ __('The page code and the server could not be read for this scan: the GreenIT and Opquast rules are incomplete.') }}</x-ui::alert>
            @endif
            @if (isset($report['errors']['gemini']))
                <x-ui::alert>{{ __('The AI reading of the page failed for this scan: only the Opquast rules that can be checked without it are included.') }}</x-ui::alert>
            @endif
            @if (isset($report['errors']['analysis']))
                <x-ui::alert>{{ __('The written analysis could not be produced for this scan.') }}</x-ui::alert>
            @endif
            @if ($selected && $selected['key'] === 'pagespeed' && isset($report['tools']['pagespeedinsights']))
                <x-scans::performance :psi="$report['tools']['pagespeedinsights']" />
            @endif
        @else
            <x-scans::simple-report :scan="$scan" :report="$report" :tools="$tools" />
        @endif
    @endif

    @if ($detail ?? null)
        <x-scans::rule-panel :detail="$detail" />
    @endif
</div>