{{-- Overall quality and the three pillars over the analyses of one address, oldest to newest. An inline SVG drawn on the server; with `links` (key => url) each quality point opens a small box with its scores and a link to that analysis (clic, Enter or Space; Escape closes it). Without `links` (the PDF) it is a plain picture. The description makes it readable by screen readers. --}}
@props(['history', 'current' => null, 'links' => null, 'max' => 30])
@php
    use Modules\Core\Support\Format;
    use Modules\Scans\Domain\Support\ChartSeries;
    use Modules\Scans\Domain\Support\Grade;

    $points = array_slice(array_values($history), -$max);
    $n = count($points);
    $w = 560; $h = 190; $left = 36; $right = 14; $top = 12; $bottom = 28;
    $x = fn (int $i) => round($left + ($w - $left - $right) * ($n === 1 ? 0.5 : $i / ($n - 1)), 1);
    $y = fn (?int $v) => round($top + ($h - $top - $bottom) * (1 - ($v ?? 0) / 100), 1);
    $series = ChartSeries::all();
    $at = fn (array $p) => Format::moment((int) $p['finishedAt']);
    // Two analyses on the same day: the axis shows the hour too.
    $sameDay = collect($points)->map(fn ($p) => $at($p)->format('Y-m-d'))->unique()->count() < $n;
    $date = fn (array $p) => Format::date($at($p), $sameDay ? 'j M, H:i' : 'j M Y');
    $long = fn (array $p) => Format::date($at($p), 'j F Y, H:i');
    $key = fn (array $p) => $p['id'] ?? $p['token'] ?? null;
    $interactive = $links !== null;
    $description = collect($points)->map(fn ($p) => $long($p).' : '.($p['scores']['quality'] ?? '–').'/100')->implode(' ; ');
@endphp
<figure class="scans__chart" @if ($interactive) x-data="evolutionChart" x-on:keydown.escape.window="close" x-on:click.outside="close" x-on:click="clickAway" @endif>
    @if ($interactive)<p class="sr-only" id="chart-help">{{ __('Use the left and right arrow keys to move between the analyses, Enter to open or close the details, Escape to close them.') }}</p>@endif
    <div class="scans__chart-plot">
        <svg viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-labelledby="chart-title chart-desc">
            <title id="chart-title">{{ __('Quality of the analyses of this address over time') }}</title>
            <desc id="chart-desc">{{ $description }}</desc>
            @foreach ([0, 25, 50, 75, 100] as $grid)
                <line class="scans__chart-grid" x1="{{ $left }}" x2="{{ $w - $right }}" y1="{{ $y($grid) }}" y2="{{ $y($grid) }}" />
                <text class="scans__chart-axis" x="{{ $left - 6 }}" y="{{ $y($grid) + 3.5 }}" text-anchor="end">{{ $grid }}</text>
            @endforeach
            @foreach ($points as $i => $p)
                @if ($n <= 6 || $i === 0 || $i === $n - 1 || $key($p) === $current)
                    <text @class(['scans__chart-axis', 'scans__chart-axis--x', 'is-end' => $i === 0 || $i === $n - 1]) x="{{ $x($i) }}" y="{{ $h - 8 }}" text-anchor="{{ $i === 0 && $n > 1 ? 'start' : ($i === $n - 1 && $n > 1 ? 'end' : 'middle') }}">{{ $date($p) }}</text>
                @endif
            @endforeach
            @foreach (array_reverse($series) as $s)
                @php
                    $serie = $s['key'];
                    $path = '';
                    $pen = 'M';
                    foreach ($points as $i => $p) {
                        $v = $p['scores'][$serie] ?? null;
                        if ($v === null) { $pen = 'M'; continue; }
                        $path .= $pen.$x($i).' '.$y($v).' ';
                        $pen = 'L';
                    }
                @endphp
                @if ($path !== '')<path class="scans__chart-line scans__chart-line--{{ $serie }}" data-family="{{ $s['family'] }}" @if ($s['sub']) data-level="sub" @endif style="--series: var(--chart-{{ $serie }})" d="{{ trim($path) }}" fill="none" />@endif
            @endforeach
            @foreach ($points as $i => $p)
                @php
                    $value = $p['scores']['quality'] ?? null;
                    $isCurrent = $key($p) === $current;
                    $label = $long($p).' : '.__('quality :score out of 100, grade :grade', ['score' => $value ?? '–', 'grade' => Grade::letter($value) ?? '–']);
                @endphp
                @if ($value !== null)
                    <circle @class(['scans__chart-dot', 'is-current' => $isCurrent]) cx="{{ $x($i) }}" cy="{{ $y($value) }}" r="{{ $isCurrent ? 5.5 : 4.5 }}" />
                    @if ($interactive)
                        <circle class="scans__chart-hit" cx="{{ $x($i) }}" cy="{{ $y($value) }}" r="15" tabindex="0" role="button" aria-label="{{ $label }}" aria-controls="tip-{{ $i }}" aria-expanded="false" aria-describedby="chart-help"
                                @if ($isCurrent) data-current @endif
                                data-tip="tip-{{ $i }}" x-on:click="toggle" x-on:keydown.enter.prevent="toggle" x-on:keydown.space.prevent="toggle"
                                x-on:keydown.arrow-left="previous" x-on:keydown.arrow-right="next" x-on:keydown.home="first" x-on:keydown.end="last" />
                    @endif
                @endif
            @endforeach
        </svg>
        @if ($interactive)
            @foreach ($points as $i => $p)
                @php $value = $p['scores']['quality'] ?? null; @endphp
                @if ($value !== null)
                    <div id="tip-{{ $i }}" hidden role="group" aria-label="{{ $long($p) }}"
                         @class(['scans__tip', 'scans__tip--below' => $y($value) / $h < 0.5])
                         data-x="{{ round($x($i) / $w * 100, 2) }}" style="left: {{ round($x($i) / $w * 100, 2) }}%; top: {{ round($y($value) / $h * 100, 2) }}%">
                        <strong class="scans__tip-title">{{ $long($p) }}</strong>
                        <dl>
                            @foreach ($series as $s)
                                @if (isset($p['scores'][$s['key']]))<div @class(['is-sub' => $s['sub']])><dt>{{ $s['label'] }}</dt><dd>{{ $p['scores'][$s['key']] }}/100</dd></div>@endif
                            @endforeach
                        </dl>
                        <div class="scans__tip-foot">
                            <x-ui::icon-button square icon="chevron-left" :label="__('Previous analysis')" data-step="-1" x-on:click="tipPrevious" />
                            @if ($key($p) === $current)
                                <span class="muted">{{ __('Analysis shown') }}</span>
                            @elseif (isset($links[$key($p)]))
                                <a href="{{ $links[$key($p)] }}" wire:navigate>{{ __('Open this analysis') }}</a>
                            @else
                                <span></span>
                            @endif
                            <x-ui::icon-button square icon="chevron-right" :label="__('Next analysis')" data-step="1" x-on:click="tipNext" />
                        </div>
                    </div>
                @endif
            @endforeach
        @endif
    </div>
    <figcaption>
        @if ($interactive)
            <p class="scans__legend-tools">
                <button type="button" class="link-button" data-all="show" x-on:click="setAllSeries">{{ __('Show all') }}</button>
                <button type="button" class="link-button" data-all="hide" x-on:click="setAllSeries">{{ __('Hide all') }}</button>
            </p>
        @endif
        <ul class="scans__legend">
            @foreach ($series as $s)
                <li @class(['is-sub' => $s['sub']])>
                    @if ($interactive)
                        {{-- A legend entry shows or hides its line. --}}
                        <button type="button" class="scans__legend-btn" data-series="{{ $s['key'] }}" aria-pressed="true" x-on:click="toggleSeries">
                            <span class="scans__legend-key scans__legend-key--{{ $s['key'] }}" style="--series: var(--chart-{{ $s['key'] }})" aria-hidden="true"></span>{{ $s['label'] }}
                        </button>
                    @else
                        <span class="scans__legend-key scans__legend-key--{{ $s['key'] }}" style="--series: var(--chart-{{ $s['key'] }})" aria-hidden="true"></span>{{ $s['label'] }}
                    @endif
                </li>
            @endforeach        </ul>
    </figcaption>
</figure>
