@php
    use Modules\Scans\Domain\Support\ChartSeries;
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\Pillars;

    // key => [label, level]: 0 the quality, 1 a pillar, 2 a sub-pillar (bold and bigger, bold, plain: the score tag follows the text).
    $rows = ['quality' => 0];
    foreach (ChartSeries::PILLARS as $pillar => $subs) {
        $rows[$pillar] = 1;
        foreach ($subs as $sub) {
            $rows[$sub] = 2;
        }
    }
    $levels = ['quality', 'pillar', 'sub'];
@endphp
<div class="stack">
    <div class="page__head scans__head-back">
        <x-ui::icon-button square icon="arrow-left" :label="__('My scans')" :href="route('scans.index')" wire:navigate.hover />
        <div class="page__title">
            <h1>{{ __('Compare analyses') }}</h1>
            <p class="page__subtitle">{{ __('Scores out of 100. The arrows show the change from the first analysis.') }}</p>
        </div>
    </div>

    @if ($unavailable)
        <x-ui::alert tone="warning">{{ __('The scan engine is not available right now. Try again in a moment.') }}</x-ui::alert>
    @else
        <x-ui::card>
            <div class="scans__table-wrap">
                <table class="scans__table scans__compare">
                    <caption class="sr-only">{{ __('Scores of the compared analyses') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Score') }}</th>
                            @foreach ($scans as $scan)
                                <th scope="col" class="scans__compare-head">
                                    <a href="{{ route('scans.show', ['id' => $scan['id']]) }}" wire:navigate.hover>{{ $scan['host'] }}</a>
                                    <x-scans::scan-tags :tags="\Modules\Scans\Domain\Support\ScanTags::for($scan)" class="scans__tags--center" />
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $key => $level)
                            @php $base = $scans[0]['scores'][$key] ?? null; @endphp
                            <tr class="scans__compare-row--{{ $levels[$level] }}">
                                <th scope="row">{{ Pillars::label($key) }}</th>
                                @foreach ($scans as $i => $scan)
                                    @php
                                        $value = $scan['scores'][$key] ?? null;
                                        $delta = $i > 0 && $value !== null && $base !== null ? $value - $base : null;
                                    @endphp
                                    <td>
                                        <div class="scans__cmp">
                                            <x-scans::grade-tag :score="$value" />
                                            @if ($delta !== null)
                                                <span @class(['scans__delta', 'scans__delta--up' => $delta > 0, 'scans__delta--down' => $delta < 0, 'scans__delta--same' => $delta === 0])>
                                                    {{ Grade::move($delta) }}
                                                    <span class="sr-only">{{ $delta > 0 ? __('better') : ($delta < 0 ? __('worse') : __('Unchanged')) }}</span>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui::card>
    @endif
</div>
