{{-- The full report (administrators): the six sub-pillars, then for one of them its tools and every rule of the tool being looked at. --}}
@props(['scan', 'report', 'section', 'tools', 'selected', 'filter', 'device'])
@php
    $pillarLabels = ['responsibility' => __('Responsibility'), 'performance' => __('Performance'), 'security' => __('Security')];
    $pillarText = [
        'responsibility' => __('A responsible website is an accessible and sober website.'),
        'performance' => __('A high-performing website is an efficient and visible website.'),
        'security' => __('A secure website is a stable and compliant website.'),
    ];
    $subLabels = ['accessibility' => __('Accessibility'), 'sobriety' => __('Sobriety'), 'efficiency' => __('Efficiency'), 'visibility' => __('Visibility'), 'stability' => __('Stability'), 'conformity' => __('Conformity')];
    $subText = [
        'accessibility' => __('An accessible website is a usable website.'), 'sobriety' => __('A sober website is a simple website.'),
        'efficiency' => __('An efficient website is a pleasant website.'), 'visibility' => __('A visible website is a credible website.'),
        'stability' => __('A stable website is a lasting website.'), 'conformity' => __('A compliant website is a reliable website.'),
    ];
    $scores = $scan['scores'] ?? [];
@endphp
<div class="stack">
    <x-ui::card :title="__('Based on 3 pillars and 6 sub-pillars')" icon="chart-bar">
        <div class="scans__pillars">
            @foreach (\Modules\Scans\Domain\Support\ReportData::PILLARS as $pillar => $subs)
                <div class="scans__pillar-card">
                    <div class="scans__pillar-head">
                        <div><h3>{{ $pillarLabels[$pillar] }}</h3><p class="muted small">{{ $pillarText[$pillar] }}</p></div>
                        <x-scans::grade :score="$scores[$pillar] ?? null" size="sm" />
                    </div>
                    @foreach ($subs as $sub)
                        <button type="button" @class(['scans__sub', 'is-active' => $section === $sub]) wire:click="setSection('{{ $sub }}')" @if ($section === $sub) aria-current="true" @endif>
                            <span class="scans__sub-text"><strong>{{ $subLabels[$sub] }}</strong><span class="muted small">{{ $subText[$sub] }}</span></span>
                            <x-scans::grade :score="$scores[$sub] ?? null" size="sm" />
                        </button>
                    @endforeach
                </div>
            @endforeach
        </div>
    </x-ui::card>

    @if ($section === '')
        <x-ui::alert tone="info">{{ __('Select a sub-pillar to see the tools that judge it and every rule they checked.') }}</x-ui::alert>
    @else
        <x-ui::card :title="$subLabels[$section]" icon="squares-2x2">
            <div class="stack">
                <p class="muted">{{ $subText[$section] }}</p>

                @if ($tools === [])
                    <p class="muted">{{ __('No tool gave a result for this sub-pillar on this analysis.') }}</p>
                @else
                    <nav class="scans__tool-tabs" aria-label="{{ __('Tools') }}">
                        @foreach ($tools as $tool)
                            <button type="button" @class(['scans__tool-tab', 'is-active' => $selected && $selected['key'] === $tool['key']]) wire:click="setTool('{{ $tool['key'] }}')" @if ($selected && $selected['key'] === $tool['key']) aria-current="true" @endif>
                                <x-scans::grade :score="$tool['score']" :letter="$tool['key'] === 'ecoindex' ? ($report['tools']['ecoindex']['grade'] ?? null) : null" size="sm" />
                                <span>{{ \Modules\Scans\Domain\Support\ReportData::toolInfo($tool['key'])['name'] }}</span>
                            </button>
                        @endforeach
                    </nav>

                    @if ($selected)
                        @if ($selected['key'] === 'pagespeed')
                            <nav class="segmented" aria-label="{{ __('Device') }}">
                                <button type="button" @class(['is-active' => $device === 'mobile']) wire:click="setDevice('mobile')"><x-ui::icon name="device-phone-mobile" /> {{ __('Mobile') }}</button>
                                <button type="button" @class(['is-active' => $device === 'desktop']) wire:click="setDevice('desktop')"><x-ui::icon name="computer-desktop" /> {{ __('Desktop') }}</button>
                            </nav>
                        @endif
                        @if (! in_array($selected['key'], ['ecoindex'], true))
                            <nav class="segmented" aria-label="{{ __('Which rules') }}">
                                @foreach (['failed' => __('To fix'), 'passed' => __('Respected'), 'all' => __('All')] as $value => $label)
                                    <button type="button" @class(['is-active' => $filter === $value]) wire:click="setFilter('{{ $value }}')">{{ $label }}</button>
                                @endforeach
                            </nav>
                        @endif
                        <x-scans::tool-panel :tool="$selected" :report="$report" :filter="$filter" :level="3" />
                    @endif
                @endif
            </div>
        </x-ui::card>
    @endif
</div>
