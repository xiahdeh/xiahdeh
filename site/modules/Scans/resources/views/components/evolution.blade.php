{{-- Analysis history: the chart of every analysis of this address that belongs to the same person (click a point for its scores and a link to that analysis). With `window` (see ChartWindow) the period can be chosen and moved with arrows; the Livewire page that shows it must have `range`, `shift`, `from`, `to` and `shiftChart()`. --}}
@props(['history', 'current', 'mode' => 'scan', 'query' => [], 'window' => null])
@php
    use Modules\Core\Support\Format;
    use Modules\Scans\Domain\Support\ChartWindow;
    $key = fn (array $p) => $p['id'] ?? $p['token'] ?? null;
    $links = collect($history)->mapWithKeys(fn ($p) => [$key($p) => \Modules\Scans\Domain\Support\SeriesLink::to($p, $mode, $query)])->all();
    // "5 Nov – 5 Dec 2026": the year once when both dates are in the same one, so the label fits on one line between the arrows.
    $rangeLabel = $window ? (($window['from']->format('Y') === $window['to']->format('Y') ? Format::date($window['from'], 'j M') : Format::date($window['from'], 'j M Y')).' – '.Format::date($window['to'], 'j M Y')) : '';
    $periods = ['1w' => __('1 week'), '1m' => __('1 month'), '3m' => __('3 months'), '6m' => __('6 months'), '9m' => __('9 months'), '1y' => __('1 year'), ChartWindow::CUSTOM => __('Customize')];
@endphp
<x-ui::card :title="__('Analysis history')" icon="arrow-trending-up">
    @if ($window)
        <div class="scans__range" x-data="rangePop">
            <div class="scans__range-nav">
                <x-ui::icon-button square icon="chevron-left" :label="__('Earlier analyses')" wire:click="shiftChart(1)" :disabled="! $window['older'] || $window['invalid']" />
                @if ($window['picking'])
                    <button type="button" class="scans__range-label scans__range-label--btn" data-range-toggle x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="chart-range-pop" aria-live="polite"><x-ui::icon name="calendar-days" /> {{ $rangeLabel }}</button>
                @else
                    <p class="scans__range-label" aria-live="polite">{{ $rangeLabel }}</p>
                @endif
                <x-ui::icon-button square icon="chevron-right" :label="__('Later analyses')" wire:click="shiftChart(-1)" :disabled="! $window['newer'] || $window['invalid']" />
            </div>
            <div class="scans__range-pick">
                <label class="sr-only" for="chart-range">{{ __('Period') }}</label>
                {{-- Not bound to the page: with the custom period chosen it shows a hidden placeholder, so "Customize" can be picked again to get the dates back (picking the entry already selected sends no event) --}}
                <select id="chart-range" class="select" x-on:change="selected">
                    @if ($window['picking'])<option value="" selected hidden disabled>{{ $periods[ChartWindow::CUSTOM] }}</option>@endif
                    @foreach ($periods as $value => $label)<option value="{{ $value }}" @selected(! $window['picking'] && $window['range'] === $value)>{{ $label }}</option>@endforeach
                </select>
                @if ($window['picking'])
                    <div class="scans__range-pop" id="chart-range-pop" role="group" aria-label="{{ __('Customize') }}" hidden x-bind:hidden="closed" x-on:keydown.escape="close" x-on:click.outside="away">
                        <label class="scans__date"><span>{{ __('From') }}</span>
                            <input id="chart-from" class="input" type="date" wire:model.live="from" max="{{ now()->format('Y-m-d') }}" @if ($window['invalid']) aria-invalid="true" aria-describedby="chart-range-error" @endif></label>
                        <label class="scans__date"><span>{{ __('To') }}</span>
                            <input id="chart-to" class="input" type="date" wire:model.live="to" max="{{ now()->format('Y-m-d') }}" @if ($window['invalid']) aria-invalid="true" aria-describedby="chart-range-error" @endif></label>
                        <button type="button" class="btn btn--sm scans__range-pop-close" x-on:click="close">{{ __('Close') }}</button>
                    </div>
                @endif
            </div>
            @if ($window['invalid'])<p class="field__error scans__range-error" id="chart-range-error" role="alert">{{ __('The start date must not be after the end date.') }}</p>@endif
        </div>
    @endif
    @if ($window && $history === [])
        <p class="muted">{{ __('No analysis in this period.') }}</p>
    @else
        <x-scans::evolution-chart :history="$history" :current="$current" :links="$links" />
    @endif
</x-ui::card>
