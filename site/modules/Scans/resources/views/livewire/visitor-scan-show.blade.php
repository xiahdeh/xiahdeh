<div class="stack" @if ($running) wire:poll.3s @endif>
    <x-scans::scan-header :scan="$scan" :tags="$tags ?? []">
        @if (! $running && ! $unavailable && ($scan['status'] ?? null) === 'done')
            <x-slot:actions>
                <x-scans::pdf-button />
                <x-scans::analysis-switch :history="$history" :current="$scan['token']" mode="public" :query="$focus ? ['section' => $focus] : []" />
            </x-slot:actions>
        @endif
    </x-scans::scan-header>

    @if ($unavailable)
        <x-ui::alert tone="warning">{{ __('The scan engine is not available right now. Try again in a moment.') }}</x-ui::alert>
    @elseif ($running)
        <x-scans::progress :scan="$scan" :note="($scan['status'] === 'queued' && $position > 0 ? trans_choice(':count analysis ahead of yours.|:count analyses ahead of yours.', $position).' ' : '').__('You will also receive the report by e-mail as soon as it is ready: you can close this page.')" />
    @elseif ($scan['status'] === 'canceled')
        <x-ui::alert tone="warning">{{ __('This analysis was canceled.') }}</x-ui::alert>
        <div><x-ui::button variant="outline" icon="arrow-path" :href="route('visitor.form')">{{ __('Start a new analysis') }}</x-ui::button></div>
    @elseif ($scan['status'] === 'error')
        <x-ui::alert tone="error">{{ __('The analysis failed. Try again in a moment.') }}</x-ui::alert>
        <div><x-ui::button variant="outline" icon="arrow-path" :href="route('visitor.form')">{{ __('Start a new analysis') }}</x-ui::button></div>
    @else
        <x-scans::scan-summary :scan="$scan" :report="$report" :history="$history" :current="$scan['token']" mode="public" :query="$focus ? ['section' => $focus] : []" :focus="$focus" />
        <x-scans::report :scan="$scan" :report="$report" :section="$section" :tools="$tools" :selected="$selected" :filter="$filter" :device="$device" :focus="$focus" :limit="\Modules\Scans\Http\Livewire\VisitorScanShow::SIMPLE_LIMIT" />
        <x-scans::cta />
    @endif

    @if ($detail ?? null)
        <x-scans::rule-panel :detail="$detail" />
    @endif
</div>