{{-- One tool of the report, top to bottom: its title with the score it gives, what it is, how its rules were judged (counts and a ring beside them), then (PageSpeed) the device and the measures of that device, the filters of the rules, and the rules themselves (a click opens the explanation in the side panel). `limit` = at most N rules in the list, and a note when there are more. --}}
@props(['tool', 'report', 'limit' => null, 'filter' => 'failed', 'device' => 'mobile', 'level' => 2])
@php
    use Modules\Scans\Domain\Support\ReportData;

    $key = $tool['key'];
    $info = ReportData::toolInfo($key);
    $listed = ReportData::filter($tool['rules'], $filter);
    $total = count($listed);
    $listed = $limit !== null ? array_slice($listed, 0, $limit) : $listed;
    $heading = 'h'.$level;
    $notRespected = $tool['failed'] + $tool['average'];
@endphp
<section class="scans__tool" aria-labelledby="tool-{{ $key }}">
    <div class="scans__tool-head">
        <{{ $heading }} id="tool-{{ $key }}" class="scans__tool-title">{{ $info['name'] }}</{{ $heading }}>
        <x-scans::grade-tag :score="$tool['score']" :letter="$key === 'ecoindex' ? ($report['tools']['ecoindex']['grade'] ?? null) : null" />
    </div>
    <div class="stack">
        <p class="muted">{{ $info['text'] }}</p>
        <a href="{{ $info['url'] }}" target="_blank" rel="noopener noreferrer" class="small">{{ __('Discover the tool') }} <x-ui::icon name="arrow-top-right-on-square" /></a>
    </div>

    @if ($key === 'ecoindex')
        @php $eco = $report['tools']['ecoindex']; @endphp
        <dl class="scans__metrics">
            <div><dt>{{ __('DOM elements') }}</dt><dd>{{ \Illuminate\Support\Number::format($eco['dom']) }}</dd></div>
            <div><dt>{{ __('Requests') }}</dt><dd>{{ \Illuminate\Support\Number::format($eco['requests']) }}</dd></div>
            <div><dt>{{ __('Page weight') }}</dt><dd>{{ __(':value MB', ['value' => \Illuminate\Support\Number::format($eco['size'], 2)]) }}</dd></div>
            <div><dt>{{ __('Water per visit') }}</dt><dd>{{ __(':value cl', ['value' => \Illuminate\Support\Number::format($eco['water'], 2)]) }}</dd></div>
            <div><dt>{{ __('Greenhouse gases per visit') }}</dt><dd>{{ __(':value g CO₂e', ['value' => \Illuminate\Support\Number::format($eco['gas'], 2)]) }}</dd></div>
        </dl>
    @else
        @if ($tool['total'] > 0)
            <div class="scans__tool-stats">
                <x-scans::rule-ring :passed="$tool['passed']" :failed="$tool['failed']" :average="$tool['average']" :neutral="$tool['neutral']" />
                <p class="scans__counts">
                    <strong>{{ trans_choice(':count rule analysed|:count rules analysed', $tool['total']) }}</strong>
                    <span class="scans__count" data-tone="passed">{{ __(':count respected', ['count' => $tool['passed']]) }}</span>
                    <span class="scans__count" data-tone="failed">{{ __(':count not respected', ['count' => $notRespected]) }}</span>
                    @if ($tool['neutral'] > 0)<span class="scans__count" data-tone="neutral">{{ __(':count not evaluated', ['count' => $tool['neutral']]) }}</span>@endif
                </p>
            </div>
        @endif

        @if ($key === 'pagespeed')
            <nav class="segmented segmented--equal" aria-label="{{ __('Device') }}">
                <button type="button" @class(['is-active' => $device === 'mobile']) wire:click="setDevice('mobile')"><x-ui::icon name="device-phone-mobile" /> {{ __('Mobile') }}</button>
                <button type="button" @class(['is-active' => $device === 'desktop']) wire:click="setDevice('desktop')"><x-ui::icon name="computer-desktop" /> {{ __('Desktop') }}</button>
            </nav>
            @if (isset($report['tools']['pagespeedinsights']))
                <x-scans::performance :psi="$report['tools']['pagespeedinsights']" :device="$device" />
            @endif
        @endif

        <nav class="segmented segmented--equal" aria-label="{{ __('Which rules') }}">
            @foreach (['failed' => __('Unmet rules'), 'passed' => __('Met rules'), 'neutral' => __('Unassessed rules'), 'all' => __('All')] as $value => $label)
                <button type="button" @class(['is-active' => $filter === $value]) wire:click="setFilter('{{ $value }}')">{{ $label }}</button>
            @endforeach
        </nav>

        @if ($listed !== [])
            <ul class="scans__rule-list">
                @foreach ($listed as $rule)
                    <li wire:key="rule-{{ $rule['key'] }}">
                        <button type="button" class="scans__rule" wire:click="openRule('{{ $rule['key'] }}')" aria-haspopup="dialog">
                            <span class="scans__status" data-status="{{ $rule['status'] }}" aria-hidden="true"></span>
                            <span class="scans__rule-title">{{ $rule['title'] }}</span>
                            @if ($rule['count'] > 0)
                                <span class="scans__count-bubble"><span class="sr-only">{{ trans_choice(':count element|:count elements', $rule['count']) }}</span><span aria-hidden="true">{{ $rule['count'] }}</span></span>
                            @endif
                            @if ($rule['ai'] ?? false)<span class="chip chip--solid">{{ __('AI') }}</span>@endif
                            <x-ui::icon name="chevron-right" />
                        </button>
                    </li>
                @endforeach
            </ul>
            @if ($limit !== null && $total > $limit)
                {{-- Says that the list stops here (the invitation to book a call is the sticky banner of the analysis). --}}
                <aside class="scans__more-points">
                    <span class="scans__info-icon" aria-hidden="true"><x-ui::icon name="information-circle" /></span>
                    <p>{{ __('You are limited to :count items per category.', ['count' => $limit]) }}</p>
                </aside>
            @endif
        @elseif ($tool['checked'] > 0 || $tool['neutral'] > 0)
            <p class="muted">{{ match ($filter) {
                'passed' => __('No rule respected here.'),
                'neutral' => __('Every rule could be evaluated here.'),
                'all' => __('Not enough data for this tool on this analysis.'),
                default => __('Nothing to fix here: well done.'),
            } }}</p>
        @else
            <p class="muted">{{ __('Not enough data for this tool on this analysis.') }}</p>
        @endif
    @endif
</section>
