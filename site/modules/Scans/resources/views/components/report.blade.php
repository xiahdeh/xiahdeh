{{-- Looking into one sub-pillar of an analysis: full screen (its tools as tabs, the device for PageSpeed, which rules to list and the rules of the tool being looked at), opened from the details of the analysis. `limit` = at most that many rules per list (a visitor, a member, an administrator looking as a client). `focus` = an iframe made for one sub-pillar: only its tools, on the page. --}}
@props(['scan', 'report', 'section', 'tools', 'selected', 'filter', 'device', 'limit' => null, 'focus' => ''])
@php
    use Modules\Scans\Domain\Support\Pillars;

    $subLabels = Pillars::labels(['accessibility', 'sobriety', 'efficiency', 'visibility', 'stability', 'conformity']);
    $subText = array_combine(array_keys($subLabels), array_map(Pillars::description(...), array_keys($subLabels)));
    $scores = $scan['scores'] ?? [];
@endphp
<div class="stack">
    @if (isset($report['errors']['browser']))
        <x-ui::alert>{{ __('The page measurements (EcoIndex, accessibility) could not be made for this scan.') }}</x-ui::alert>
    @endif
    @if (isset($report['errors']['page']))
        <x-ui::alert>{{ __('The page code and the server could not be read for this scan: the GreenIT and Opquast rules are incomplete.') }}</x-ui::alert>
    @endif

    @if ($section !== '')
        @if ($focus !== '')
            {{-- An iframe made for one sub-pillar: its tools stay on the page. --}}
            <x-ui::card :title="$subLabels[$section]" icon="squares-2x2">
                <x-scans::section-explorer :text="$subText[$section]" :report="$report" :tools="$tools" :selected="$selected" :filter="$filter" :device="$device" :limit="$limit" />
            </x-ui::card>
        @else
            <x-scans::section-sheet :title="$subLabels[$section]" :score="$scores[$section] ?? null">
                <x-scans::section-explorer :text="$subText[$section]" :report="$report" :tools="$tools" :selected="$selected" :filter="$filter" :device="$device" :limit="$limit" />
            </x-scans::section-sheet>
        @endif
    @endif
</div>
