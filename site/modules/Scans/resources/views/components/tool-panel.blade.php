{{-- One tool of the report: what it is, the score it gives, how its rules were judged (a ring beside the grade, and counts), and its rules (a click opens the explanation in the side panel). `limit` = the simple report's "first N". --}}
@props(['tool', 'report', 'limit' => null, 'filter' => 'failed', 'level' => 2])
@php
    $key = $tool['key'];
    $info = \Modules\Scans\Domain\Support\ReportData::toolInfo($key);
    $rules = collect($tool['rules']);
    $listed = match ($limit !== null ? 'failed' : $filter) {
        'passed' => $rules->where('status', 'passed'),
        'all' => $rules,
        default => $rules->whereIn('status', ['failed', 'average']),
    };
    $total = $listed->count();
    $listed = $limit !== null ? $listed->take($limit) : $listed;
    $heading = 'h'.$level;
@endphp
<section class="scans__tool" aria-labelledby="tool-{{ $key }}">
    <div class="scans__tool-head">
        <div class="stack">
            <{{ $heading }} id="tool-{{ $key }}" class="scans__tool-title">{{ $info['name'] }}</{{ $heading }}>
            <p class="muted">{{ $info['text'] }}</p>
            <a href="{{ $info['url'] }}" target="_blank" rel="noopener noreferrer" class="small">{{ __('Discover the tool') }} <x-ui::icon name="arrow-top-right-on-square" /></a>
        </div>
        <div class="scans__tool-score">
            <x-scans::grade :score="$tool['score']" :letter="$key === 'ecoindex' ? ($report['tools']['ecoindex']['grade'] ?? null) : null" :label="$info['name']" />
            @if ($tool['total'] > 0)
                <x-scans::rule-ring :passed="$tool['passed']" :failed="$tool['failed']" :average="$tool['average']" :neutral="$tool['neutral']" />
            @endif
        </div>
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
            <p class="scans__counts">
                <strong>{{ trans_choice(':count rule analysed|:count rules analysed', $tool['total']) }}</strong>
                <span class="scans__count" data-tone="passed">{{ __(':count respected', ['count' => $tool['passed']]) }}</span>
                <span class="scans__count" data-tone="failed">{{ __(':count failed', ['count' => $tool['failed']]) }}</span>
                @if ($tool['average'] > 0)<span class="scans__count" data-tone="average">{{ __(':count to improve', ['count' => $tool['average']]) }}</span>@endif
                @if ($tool['neutral'] > 0)<span class="scans__count" data-tone="neutral">{{ __(':count not evaluated', ['count' => $tool['neutral']]) }}</span>@endif
            </p>
        @endif
        @if ($listed->isNotEmpty())
            <ul class="scans__rule-list">
                @foreach ($listed as $rule)
                    <li wire:key="rule-{{ $rule['key'] }}">
                        <button type="button" class="scans__rule" wire:click="openRule('{{ $rule['key'] }}')" aria-haspopup="dialog">
                            <span class="scans__status" data-status="{{ $rule['status'] }}" aria-hidden="true"></span>
                            <span class="scans__rule-title">{{ $rule['title'] }}</span>
                            <span class="sr-only">{{ match ($rule['status']) { 'passed' => __('Respected'), 'average' => __('To improve'), default => __('Failed') } }}</span>
                            @if ($rule['count'] > 0)<span class="muted small">{{ trans_choice(':count element|:count elements', $rule['count']) }}</span>@endif
                            @if ($rule['ai'] ?? false)<span class="chip chip--solid">{{ __('AI') }}</span>@endif
                            <x-ui::icon name="chevron-right" />
                        </button>
                    </li>
                @endforeach
            </ul>
            @if ($limit !== null && $total > $limit)
                {{-- Not a number: the point is to make the reader want to see the rest, with someone. --}}
                <aside class="scans__more-points">
                    <x-ui::icon name="light-bulb" />
                    <p>{{ __('Other points can be improved.') }}</p>
                    <a class="btn btn--sm" href="{{ \Modules\Scans\Domain\Support\ReportSettings::bookingUrl() }}" target="_blank" rel="noopener">{{ __('Let’s review them together') }}</a>
                </aside>
            @endif
        @elseif ($tool['checked'] > 0)
            <p>{{ $filter === 'passed' && $limit === null ? __('No rule respected here.') : __('Nothing to fix here: well done.') }}</p>
        @else
            <p class="muted">{{ __('Not enough data for this tool on this analysis.') }}</p>
        @endif
    @endif
</section>