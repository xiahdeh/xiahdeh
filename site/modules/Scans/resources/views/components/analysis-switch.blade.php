{{-- Header button: a list of the analyses of this address (the same person's) to open another one. Not shown when there is only one. --}}
@props(['history', 'current', 'mode' => 'scan', 'query' => []])
@if (count($history) > 1)
    <div class="dropdown" x-data="dropdown" x-on:keydown.escape.window="escape" x-on:click.outside="close">
        <x-ui::icon-button square icon="clock" :label="__('Analysis history')" x-ref="trigger" x-on:click="toggle" x-bind:aria-expanded="open" aria-haspopup="true" />
        <div class="dropdown__panel scans__switch" x-cloak x-show="open" x-transition.opacity.duration.120ms>
            <p class="scans__switch-title">{{ __('Analysis history') }}</p>
            @foreach (array_reverse($history) as $p)
                @php $isCurrent = \Modules\Scans\Domain\Support\SeriesLink::key($p) === $current; @endphp
                <a href="{{ \Modules\Scans\Domain\Support\SeriesLink::to($p, $mode, $query) }}" wire:navigate x-on:click="close" @class(['dropdown__item', 'scans__switch-item', 'is-current' => $isCurrent]) @if ($isCurrent) aria-current="page" @endif>
                    <x-scans::grade :letter="\Modules\Scans\Domain\Support\Grade::letter($p['scores']['quality'] ?? null)" size="sm" />
                    <span>
                        {{ \Modules\Core\Support\Format::date(\Modules\Core\Support\Format::moment((int) $p['finishedAt']), 'j F Y, H:i') }}
                        <small class="scans__pct--{{ strtolower(\Modules\Scans\Domain\Support\Grade::letter($p['scores']['quality'] ?? null) ?? 'na') }}">{{ $p['scores']['quality'] ?? '–' }}%</small>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
@endif
