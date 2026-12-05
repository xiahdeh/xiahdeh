{{-- What one sub-pillar shows: its tools as tabs, the tool being looked at (title, score, counts, device, filters and rules: see tool-panel). `limit` = at most that many rules per list. --}}
@props(['text', 'report', 'tools', 'selected', 'filter', 'device', 'limit' => null])
<div class="stack">
    <p class="scans__summary-text">{{ $text }}</p>

    @if ($tools === [])
        <p class="muted">{{ __('No tool gave a result for this sub-pillar on this analysis.') }}</p>
    @else
        <nav class="segmented segmented--equal" aria-label="{{ __('Tools') }}">
            @foreach ($tools as $tool)
                <button type="button" @class(['is-active' => $selected && $selected['key'] === $tool['key']]) wire:click="setTool('{{ $tool['key'] }}')" @if ($selected && $selected['key'] === $tool['key']) aria-current="true" @endif>{{ \Modules\Scans\Domain\Support\ReportData::toolInfo($tool['key'])['name'] }}</button>
            @endforeach
        </nav>

        @if ($selected)
            <x-scans::tool-panel :tool="$selected" :report="$report" :filter="$filter" :device="$device" :limit="$limit" :level="3" />
        @endif
    @endif
</div>
