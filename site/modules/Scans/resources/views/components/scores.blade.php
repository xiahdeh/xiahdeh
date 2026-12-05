{{-- The overall quality, the three pillars and their six sub-pillars as a two-ring donut: the inner ring has one arc per pillar, the outer ring two arcs per pillar (its sub-pillars), each filled in proportion to its score and coloured like its line in the progress chart (a sub-pillar is a darker or lighter shade of its pillar). The list beside it says the same in words (the picture is decorative). --}}
@props(['scores' => []])
@php
    use Modules\Scans\Domain\Support\ChartSeries;
    use Modules\Scans\Domain\Support\Grade;

    $labels = collect(ChartSeries::all())->pluck('label', 'key')->all();
    $c = 110;                                   // centre of the 220 x 220 picture
    $rings = ['pillar' => ['r' => 76, 'span' => 120, 'gap' => 5], 'sub' => ['r' => 96, 'span' => 60, 'gap' => 4]];
    // One arc: a circle drawn as a dash of `length` degrees (pathLength = 360), turned to start at `start` degrees from the top.
    $arc = fn (string $ring, int $index, string $key) => [
        'key' => $key, 'r' => $rings[$ring]['r'],
        'rotate' => $index * $rings[$ring]['span'] - 90 + $rings[$ring]['gap'] / 2,
        'full' => $rings[$ring]['span'] - $rings[$ring]['gap'],
        'value' => ($rings[$ring]['span'] - $rings[$ring]['gap']) * min(max($scores[$key] ?? 0, 0), 100) / 100,
        'title' => $labels[$key].' : '.(isset($scores[$key]) ? $scores[$key].'/100' : '–'),
    ];
    $arcs = [];
    $n = 0;
    foreach (ChartSeries::PILLARS as $pillar => $subs) {
        $arcs[] = $arc('pillar', array_search($pillar, array_keys(ChartSeries::PILLARS), true), $pillar);
        foreach ($subs as $sub) {
            $arcs[] = $arc('sub', $n++, $sub);
        }
    }
    $letter = fn (string $key) => Grade::letter($scores[$key] ?? null);
    $value = fn (string $key) => isset($scores[$key]) ? $scores[$key].'/100' : '–';
    // The same line for the quality, a pillar and a sub-pillar: colour, name, score, grade.
    $row = fn (string $key) => ['key' => $key, 'label' => $labels[$key], 'value' => $value($key), 'letter' => $letter($key)];
@endphp
<x-ui::card :title="__('Overall quality')" icon="chart-bar">
    <div class="scans__score">
        <svg class="scans__donut" viewBox="0 0 220 220" aria-hidden="true" focusable="false">
            @foreach ($arcs as $a)
                <circle class="scans__donut-track" style="--series: var(--chart-{{ $a['key'] }})" cx="{{ $c }}" cy="{{ $c }}" r="{{ $a['r'] }}" fill="none" pathLength="360" stroke-dasharray="{{ $a['full'] }} 360" transform="rotate({{ $a['rotate'] }} {{ $c }} {{ $c }})" />
            @endforeach
            @foreach ($arcs as $a)
                @if ($a['value'] > 0)
                    <circle class="scans__donut-arc" style="--series: var(--chart-{{ $a['key'] }})" cx="{{ $c }}" cy="{{ $c }}" r="{{ $a['r'] }}" fill="none" pathLength="360" stroke-dasharray="{{ round($a['value'], 2) }} 360" transform="rotate({{ $a['rotate'] }} {{ $c }} {{ $c }})"><title>{{ $a['title'] }}</title></circle>
                @endif
            @endforeach
            <text class="scans__donut-score" x="{{ $c }}" y="{{ $c + 4 }}" text-anchor="middle">{{ $scores['quality'] ?? '–' }}</text>
            <text class="scans__donut-label" x="{{ $c }}" y="{{ $c + 26 }}" text-anchor="middle">{{ __('Quality') }}</text>
        </svg>

        <ul class="scans__scorelist">
            <li>
                @php $r = $row('quality'); @endphp
                <div class="scans__scorerow">
                    <span class="scans__swatch" style="--series: var(--chart-quality)" aria-hidden="true"></span>
                    <strong>{{ $r['label'] }}</strong>
                    <span class="scans__scorerow-value">{{ $r['value'] }}</span>
                    <span class="scans__letter scans__letter--{{ strtolower($r['letter'] ?? 'na') }}" aria-label="{{ __('Grade') }} {{ $r['letter'] ?? __('n/a') }}">{{ $r['letter'] ?? '–' }}</span>
                </div>
            </li>
            @foreach (ChartSeries::PILLARS as $pillar => $subs)
                <li>
                    @php $r = $row($pillar); @endphp
                    <div class="scans__scorerow">
                        <span class="scans__swatch" style="--series: var(--chart-{{ $pillar }})" aria-hidden="true"></span>
                        <strong>{{ $r['label'] }}</strong>
                        <span class="scans__scorerow-value">{{ $r['value'] }}</span>
                        <span class="scans__letter scans__letter--{{ strtolower($r['letter'] ?? 'na') }}" aria-label="{{ __('Grade') }} {{ $r['letter'] ?? __('n/a') }}">{{ $r['letter'] ?? '–' }}</span>
                    </div>
                    <ul class="scans__scorelist-sub">
                        @foreach ($subs as $sub)
                            @php $r = $row($sub); @endphp
                            <li class="scans__scorerow">
                                <span class="scans__swatch" style="--series: var(--chart-{{ $sub }})" aria-hidden="true"></span>
                                <span>{{ $r['label'] }}</span>
                                <span class="scans__scorerow-value">{{ $r['value'] }}</span>
                                <span class="scans__letter scans__letter--sm scans__letter--{{ strtolower($r['letter'] ?? 'na') }}" aria-label="{{ __('Grade') }} {{ $r['letter'] ?? __('n/a') }}">{{ $r['letter'] ?? '–' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </div>
</x-ui::card>
