{{-- Progress over time: the chart of every analysis of this address that belongs to the same person (click a point for its scores and a link to that analysis). With `window` (see ChartWindow) the period can be chosen and moved with arrows; the Livewire page that shows it must have `range`, `shift`, `from`, `to` and `shiftChart()`. --}}
@props(['history', 'current', 'mode' => 'scan', 'query' => [], 'window' => null])
@php
    use Modules\Core\Support\Format;
    use Modules\Scans\Domain\Support\ChartWindow;
    $key = fn (array $p) => $p['id'] ?? $p['token'] ?? null;
    $links = collect($history)->mapWithKeys(fn ($p) => [$key($p) => \Modules\Scans\Domain\Support\SeriesLink::to($p, $mode, $query)])->all();
    $periods = ['1w' => __('1 week'), '1m' => __('1 month'), '3m' => __('3 months'), '6m' => __('6 months'), '9m' => __('9 months'), '1y' => __('1 year'), ChartWindow::CUSTOM => __('Custom period')];
@endphp
<x-ui::card :title="__('Progress over time')" icon="arrow-trending-up">
    @if ($window)
        <div class="scans__range">
            <div class="scans__range-nav">
                @unless ($window['custom'])
                    <x-ui::icon-button square icon="chevron-left" :label="__('Earlier analyses')" wire:click="shiftChart(1)" :disabled="! $window['older']" />
                @endunless
                <p class="scans__range-label" aria-live="polite">{{ Format::date($window['from'], 'j M Y') }} – {{ Format::date($window['to'], 'j M Y') }}</p>
                @unless ($window['custom'])
                    <x-ui::icon-button square icon="chevron-right" :label="__('Later analyses')" wire:click="shiftChart(-1)" :disabled="! $window['newer']" />
                @endunless
            </div>
            <div class="scans__range-pick">
                <label class="sr-only" for="chart-range">{{ __('Period') }}</label>
                <select id="chart-range" class="select" wire:model.live="range">
                    @foreach ($periods as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
                @if ($window['custom'])
                    <label class="sr-only" for="chart-from">{{ __('From') }}</label>
                    <input id="chart-from" class="input" type="date" wire:model.live="from" max="{{ now()->format('Y-m-d') }}">
                    <label class="sr-only" for="chart-to">{{ __('To') }}</label>
                    <input id="chart-to" class="input" type="date" wire:model.live="to" max="{{ now()->format('Y-m-d') }}">
                @endif
            </div>
        </div>
    @endif
    @if ($window && $history === [])
        <p class="muted">{{ __('No analysis in this period.') }}</p>
    @else
        <x-scans::evolution-chart :history="$history" :current="$current" :links="$links" />
    @endif
</x-ui::card>
