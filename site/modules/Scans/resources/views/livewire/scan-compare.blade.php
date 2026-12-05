@php
    use Modules\Scans\Domain\Support\Pillars;

    $rows = [
        'quality' => [Pillars::label('quality'), 0],
        'responsibility' => [Pillars::label('responsibility'), 0], 'accessibility' => [Pillars::label('accessibility'), 1], 'sobriety' => [Pillars::label('sobriety'), 1],
        'performance' => [Pillars::label('performance'), 0], 'efficiency' => [Pillars::label('efficiency'), 1], 'visibility' => [Pillars::label('visibility'), 1],
        'security' => [Pillars::label('security'), 0], 'stability' => [Pillars::label('stability'), 1], 'conformity' => [Pillars::label('conformity'), 1],
    ];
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
                                        @if ($delta !== null)
                                            <span @class(['scans__delta', 'scans__delta--up' => $delta > 0, 'scans__delta--down' => $delta < 0, 'scans__delta--same' => $delta === 0])>
                                                {{ $delta > 0 ? '+'.$delta : ($delta < 0 ? '−'.abs($delta) : '=') }}
                                                <span class="sr-only">{{ $delta > 0 ? __('better') : ($delta < 0 ? __('worse') : __('Unchanged')) }}</span>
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
