{{-- The details of the analysis: the overall quality and the three pillars with their six sub-pillars as a web (radar) chart (one spoke per pillar and sub-pillar, in the order of the hexagon scheme: a point sits at its score, the tip of the spoke being 100% and the centre 0%, the centre itself holds the quality), then the same scores as a list in which a sub-pillar opens its details (see report). A click on a point or on a name opens or closes a small box with the score. The picture is hidden from screen readers: the list says the same in words. --}}
@props(['scores' => []])
@php
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\Pillars;
    use Modules\Scans\Domain\Support\ChartSeries;

    // Clockwise from the top; a pillar sits between its two sub-pillars.
    $spokes = ['responsibility', 'sobriety', 'stability', 'security', 'conformity', 'visibility', 'performance', 'efficiency', 'accessibility'];
    $pillars = array_keys(ChartSeries::PILLARS);
    $cx = 280;
    $cy = 175;
    $radius = 120;
    $at = fn (int $i, float $r) => [$cx + $r * sin(deg2rad($i * 360 / count($spokes))), $cy - $r * cos(deg2rad($i * 360 / count($spokes)))];
    $tone = fn (string $key) => strtolower(Grade::letter($scores[$key] ?? null) ?? 'na');
    $text = fn (string $key) => isset($scores[$key]) ? $scores[$key].'%' : '–';
    $points = fn (array $coordinates) => implode(' ', array_map(fn ($p) => round($p[0], 1).','.round($p[1], 1), $coordinates));

    $rings = array_map(fn (int $level) => $points(array_map(fn ($i) => $at($i, $radius * $level / 100), array_keys($spokes))), [20, 40, 60, 80, 100]);
    $shape = $points(array_map(fn ($i) => $at($i, $radius * min(max($scores[$spokes[$i]] ?? 0, 0), 100) / 100), array_keys($spokes)));

    $axes = [];
    foreach ($spokes as $i => $key) {
        [$px, $py] = $at($i, $radius * min(max($scores[$key] ?? 0, 0), 100) / 100);
        [$tx, $ty] = $at($i, $radius + 16);
        $sin = sin(deg2rad($i * 360 / count($spokes)));
        $cos = cos(deg2rad($i * 360 / count($spokes)));
        $axes[] = [
            'key' => $key, 'label' => Pillars::label($key), 'emoji' => Pillars::emoji($key), 'name' => Pillars::name($key), 'pillar' => in_array($key, $pillars, true),
            'score' => $text($key), 'tone' => $tone($key), 'px' => round($px, 1), 'py' => round($py, 1), 'tx' => round($tx, 1),
            'ty' => round($ty + ($cos > 0.5 ? -2 : ($cos < -0.5 ? 14 : 6)), 1), 'anchor' => abs($sin) < 0.2 ? 'middle' : ($sin > 0 ? 'start' : 'end'),
            'tip' => $at($i, $radius),
        ];
    }
    $labels = collect(ChartSeries::all())->pluck('label', 'key')->all();
@endphp
<x-ui::card :title="__('Analysis details')" icon="chart-bar">
    <div class="stack">
    <p class="scans__summary-text">{{ __('Click on a section to see its details: the tools, the rules and what to fix.') }}</p>
    <div class="scans__overview">
        <div class="scans__radar" x-data="radarTip" x-on:click="toggle" x-on:click.outside="close" x-on:keydown.escape.window="close">
            <svg viewBox="0 0 560 330" aria-hidden="true" focusable="false">
                @foreach ($rings as $ring)
                    <polygon class="scans__radar-ring" points="{{ $ring }}" />
                @endforeach
                @foreach ($axes as $a)
                    <line class="scans__radar-spoke" x1="{{ $cx }}" y1="{{ $cy }}" x2="{{ round($a['tip'][0], 1) }}" y2="{{ round($a['tip'][1], 1) }}" />
                @endforeach
                <polygon class="scans__radar-shape" points="{{ $shape }}" />
                <g class="scans__radar-hub" data-label="{{ __('Overall quality') }}" data-score="{{ $text('quality') }}" data-tone="{{ $tone('quality') }}">
                    <circle class="scans__radar-pt" cx="{{ $cx }}" cy="{{ $cy }}" r="19" style="fill: var(--grade-{{ $tone('quality') }})" />
                    <text class="scans__radar-hub-score" x="{{ $cx }}" y="{{ $cy + 5 }}" text-anchor="middle">{{ $scores['quality'] ?? '–' }}@if (isset($scores['quality']))<tspan class="scans__radar-hub-unit">%</tspan>@endif</text>
                </g>
                @foreach ($axes as $a)
                    <g @class(['scans__radar-axis', 'scans__radar-axis--pillar' => $a['pillar']]) data-label="{{ $a['label'] }}" data-score="{{ $a['score'] }}" data-tone="{{ $a['tone'] }}">
                        <circle class="scans__radar-hit" cx="{{ $a['px'] }}" cy="{{ $a['py'] }}" r="16" />
                        <circle class="scans__radar-pt" cx="{{ $a['px'] }}" cy="{{ $a['py'] }}" r="{{ $a['pillar'] ? 7 : 6 }}" style="fill: var(--grade-{{ $a['tone'] }})" />
                        <text class="scans__radar-label" x="{{ $a['tx'] }}" y="{{ $a['ty'] }}" text-anchor="{{ $a['anchor'] }}"><tspan class="scans__radar-emoji">{{ $a['emoji'] }}</tspan><tspan class="scans__radar-name"> {{ $a['name'] }}</tspan></text>
                    </g>
                @endforeach
            </svg>
            <div class="scans__radar-tip" x-ref="tip" hidden role="presentation"><span x-ref="name"></span><strong x-ref="score"></strong></div>
        </div>

        <ul class="scans__scorelist">
            <li>
                <div class="scans__scorerow scans__scorerow--quality">
                    <span class="scans__scorehead"><strong>{{ $labels['quality'] }}</strong><x-scans::grade-tag :score="$scores['quality'] ?? null" /></span>
                </div>
            </li>
            @foreach (ChartSeries::PILLARS as $pillar => $subs)
                <li>
                    <div class="scans__scorerow scans__scorerow--pillar">
                        <span class="scans__scorename"><span class="scans__scorehead"><strong>{{ $labels[$pillar] }}</strong><x-scans::grade-tag :score="$scores[$pillar] ?? null" /></span><span class="scans__scorename-text">{{ Pillars::description($pillar) }}</span></span>
                    </div>
                    <ul class="scans__scorelist-sub">
                        @foreach ($subs as $sub)
                            <li>
                                <button type="button" class="scans__scorerow scans__scorerow--sub" wire:click="setSection('{{ $sub }}')" aria-haspopup="dialog">
                                    <span class="scans__scorename"><span class="scans__scorehead"><span>{{ $labels[$sub] }}</span><x-scans::grade-tag :score="$scores[$sub] ?? null" /></span><span class="scans__scorename-text">{{ Pillars::description($sub) }}</span></span>
                                    <x-ui::icon name="chevron-right" />
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </div>
    </div>
</x-ui::card>
