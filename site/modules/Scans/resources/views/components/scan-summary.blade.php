{{-- What is true of the whole analysis, whatever the report shown below: the overall quality next to the progress chart (two blocks side by side on a computer), then the written analysis. `focus` = one sub-pillar only (an iframe made for a page about that subject). --}}
@props(['scan', 'report' => [], 'history' => [], 'chart' => null, 'current' => null, 'mode' => 'scan', 'query' => [], 'focus' => null])
@if ($focus)
    @php $focusLabels = ['accessibility' => __('Accessibility'), 'sobriety' => __('Sobriety'), 'efficiency' => __('Efficiency'), 'visibility' => __('Visibility'), 'stability' => __('Stability'), 'conformity' => __('Conformity')]; @endphp
    <x-ui::card :title="$focusLabels[$focus]" icon="squares-2x2">
        <x-scans::grade :score="$scan['scores'][$focus] ?? null" size="lg" :label="$focusLabels[$focus]" />
    </x-ui::card>
@else
    @php $several = count($history) > 1; @endphp
    <div @class(['scans__duo', 'scans__duo--single' => ! $several])>
        <x-scans::scores :scores="$scan['scores'] ?? []" />
        @if ($several)
            <x-scans::evolution :history="$chart['points'] ?? $history" :window="$chart" :current="$current" :mode="$mode" :query="$query" />
        @endif
    </div>
@endif

@isset($report['analysis'])
    <x-scans::analysis :analysis="$report['analysis']" />
@endisset
