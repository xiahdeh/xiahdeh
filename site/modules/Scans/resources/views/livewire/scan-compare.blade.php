@php
        
    $rows = [
        'quality' => [__('Overall quality'), 0],
        'responsibility' => [__('Responsibility'), 0], 'accessibility' => [__('Accessibility'), 1], 'sobriety' => [__('Sobriety'), 1],
        'performance' => [__('Performance'), 0], 'efficiency' => [__('Efficiency'), 1], 'visibility' => [__('Visibility'), 1],
        'security' => [__('Security'), 0], 'stability' => [__('Stability'), 1], 'conformity' => [__('Conformity'), 1],
    ];
@endphp
<div class="stack">
    <div class="page__head">
        <div class="page__title">
            <h1>{{ __('Compare analyses') }}</h1>
            <p class="page__subtitle">{{ __('Scores out of 100. The arrows show the change from the first analysis.') }}</p>
        </div>
        <x-ui::icon-button square icon="arrow-left" :label="__('My scans')" :href="route('scans.index')" wire:navigate.hover />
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
                        @foreach ($rows as $key => [$label, $level])
                            @php $base = $scans[0]['scores'][$key] ?? null; @endphp
                            <tr @class(['scans__compare-sub' => $level === 1])>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($scans as $i => $scan)
                                    @php
                                        $value = $scan['scores'][$key] ?? null;
                                        $delta = $i > 0 && $value !== null && $base !== null ? $value - $base : null;
                                    @endphp
                                    <td>
                                        <x-scans::grade :score="$value" size="sm" />
                                        @if ($delta !== null && $delta !== 0)
                                            <span @class(['scans__delta', 'scans__delta--up' => $delta > 0, 'scans__delta--down' => $delta < 0])>
                                                {{ $delta > 0 ? '▲' : '▼' }} {{ abs($delta) }}
                                                <span class="sr-only">{{ $delta > 0 ? __('better') : __('worse') }}</span>
                                            </span>
                                        @endif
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
