{{-- What is true of the whole analysis, whatever the report shown below: the details (the web chart and the scores), the history of the analyses (when there are several), then the action plan (not on a page made for one sub-pillar). `focus` = one sub-pillar only (an iframe made for a page about that subject). --}}
@props(['scan', 'report' => [], 'history' => [], 'chart' => null, 'current' => null, 'mode' => 'scan', 'query' => [], 'focus' => null])
@if ($focus)
    @php
        $focusLabels = \Modules\Scans\Domain\Support\Pillars::labels(['accessibility', 'sobriety', 'efficiency', 'visibility', 'stability', 'conformity']);
    @endphp
    <x-ui::card :title="$focusLabels[$focus]" icon="squares-2x2">
        <x-scans::grade :score="$scan['scores'][$focus] ?? null" size="lg" :label="\Modules\Scans\Domain\Support\Pillars::name($focus)" silent />
    </x-ui::card>
@else
    <x-scans::details :scores="$scan['scores'] ?? []" />
    @if (count($history) > 1)
        <x-scans::evolution :history="$chart['points'] ?? $history" :window="$chart" :current="$current" :mode="$mode" :query="$query" />
    @endif
@endif

@if (! $focus && ($scan['scores'] ?? []) !== [])
    <x-scans::analysis :scores="$scan['scores']" :report="$report" />
@endif
