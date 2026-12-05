@php
    use Modules\Scans\Domain\Support\Pillars;
    use Modules\Core\Support\Format;
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\ReportData;

    $scores = $scan['scores'] ?? [];
    $quality = $scores['quality'] ?? null;
    $hex = fn (?int $score, string $size = '') => '<span class="hex hex--'.strtolower(Grade::letter($score) ?? 'na').($size ? " hex--$size" : '').'">'.(Grade::letter($score) ?? '–').'</span>';
    $pillarLabels = Pillars::labels(['responsibility', 'performance', 'security']);
    $pillarText = ['responsibility' => __('Accessible and sober'), 'performance' => __('Efficient and visible'), 'security' => __('Stable and compliant')];
    $subLabels = Pillars::labels(['accessibility', 'sobriety', 'efficiency', 'visibility', 'stability', 'conformity']);
    $date = Format::date(Format::moment($scan['finishedAt'] ?? $scan['createdAt'] ?? now()->getTimestampMs()), 'j F Y');
    $evolutionRows = Pillars::labels(['quality', 'responsibility', 'performance', 'security']);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Quality analysis of :host', ['host' => $scan['host']]) }}</title>
    <style>{!! $css !!}</style>
</head>
<body>
<section class="cover">
    <img class="cover__logo" src="{{ $logo }}" alt="{{ config('xiahdeh.name') }}">
    <span class="cover__tag">{{ __('Web quality report') }}</span>
    <h1>{{ __('Is your website of high quality?') }}</h1>
    <p class="cover__site">{{ $scan['url'] }}</p>
    <ul class="cover__tags">@foreach ($tags as $tag)<li>{{ $tag['text'] }}</li>@endforeach</ul>
    <div class="cover__grade">
        <div>{!! $hex($quality, 'lg') !!}<span class="score">{{ $quality !== null ? $quality.'%' : '' }}</span></div>
        <p class="cover__verdict">{{ Grade::verdict($quality) }}</p>
    </div>
    <div class="cover__foot"><span>{{ config('xiahdeh.name') }} · {{ parse_url((string) config('xiahdeh.site_url'), PHP_URL_HOST) }}</span><span>{{ config('xiahdeh.support_email') }}</span></div>
</section>

<main>
    <section class="section">
        <span class="eyebrow">{{ __('Your results') }}</span>
        <h2>{{ __('Details on the pillars and sub-pillars') }}</h2>
        <div class="pillars">
            @foreach (ReportData::PILLARS as $pillar => $subs)
                <div class="card">
                    <div class="pillar__head">
                        <div><h3>{{ $pillarLabels[$pillar] }}</h3><p>{{ $pillarText[$pillar] }}</p></div>
                        <div>{!! $hex($scores[$pillar] ?? null) !!}<span class="score">{{ isset($scores[$pillar]) ? $scores[$pillar].'%' : '' }}</span></div>
                    </div>
                    @foreach ($subs as $sub)
                        <div class="sub">
                            <strong>{{ $subLabels[$sub] }}</strong>
                            <div>{!! $hex($scores[$sub] ?? null, 'sm') !!}<span class="score">{{ isset($scores[$sub]) ? $scores[$sub] : '' }}</span></div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>

    @php
        $currentKey = $scan['id'] ?? $scan['token'] ?? null;
        $position = collect($history)->search(fn ($p) => ($p['id'] ?? $p['token'] ?? null) === $currentKey);
        $previous = $position !== false && $position > 0 ? $history[$position - 1] : null;
    @endphp
    @if (count($history) > 1)
        <section class="section">
            <span class="eyebrow">{{ __('Progress') }}</span>
            <h2>{{ __('Analysis history') }}</h2>
            <div class="card">
                <x-scans::evolution-chart :history="$history" :current="$currentKey" />
                @if ($previous)
                    <p class="muted">{{ __('Change since the analysis of :date.', ['date' => Format::date(Format::moment($previous['finishedAt']), 'j F Y')]) }}</p>
                    <ul class="evolution">
                        @foreach ($evolutionRows as $key => $label)
                            @php
                                $now = $scores[$key] ?? null;
                                $before = $previous['scores'][$key] ?? null;
                                $delta = $now !== null && $before !== null ? $now - $before : null;
                            @endphp
                            <li>
                                <strong>{{ $label }}</strong>
                                <span class="values">{!! $hex($before, 'sm') !!} → {!! $hex($now, 'sm') !!}</span>
                                <span @class(['up' => $delta > 0, 'down' => $delta < 0])>@if ($delta === null)@elseif ($delta === 0){{ __('Unchanged') }}@else{{ $delta > 0 ? '▲ +'.$delta : '▼ −'.abs($delta) }} {{ __('points') }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    @endif
    @if ($scores !== [])
        @php $plan = \Modules\Scans\Domain\Support\ActionPlan::for($scores); @endphp
        <section class="section">
            <span class="eyebrow">{{ __('In plain words') }}</span>
            <h2>{{ __('Action plan') }}</h2>
            <p class="lead">{{ $plan['summary'] }}</p>
            <ol class="actions">
                @foreach ($plan['points'] as $point)
                    <li>
                        <span class="actions__rank" style="background: var(--grade-{{ $point['tone'] }})">{{ $point['letter'] }}</span>
                        <strong>{{ $point['label'] }}</strong>
                        @foreach ($point['subs'] as $sub)<span class="tag" style="background: var(--grade-{{ $sub['tone'] }})">{{ $sub['label'] }}@if ($sub['score'] !== null) • {{ $sub['score'] }}%@endif</span>@endforeach
                        <span class="muted">{{ $point['text'] }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($tools !== [])
        <section class="section">
            <span class="eyebrow">{{ __('Priorities') }}</span>
            <h2>{{ __('What to improve, tool by tool') }}</h2>
            @foreach ($tools as $tool)
                @php
                    $info = ReportData::toolInfo($tool['key']);
                    $unmet = ReportData::filter($tool['rules'], 'failed');
                    $points = array_slice($unmet, 0, $limit);
                    $more = count($unmet) - count($points);
                @endphp
                <div class="card tool">
                    <div class="tool__head">
                        <div><h3>{{ $info['name'] }}</h3><p>{{ $info['text'] }}</p></div>
                        <div>{!! $hex($tool['score'], 'sm') !!}<span class="score">{{ $tool['score'] !== null ? $tool['score'].'%' : '' }}</span></div>
                    </div>
                    @if ($tool['key'] === 'ecoindex')
                        @php $eco = $report['tools']['ecoindex']; @endphp
                        <dl class="metrics">
                            <div><dt>{{ __('DOM elements') }}</dt><dd>{{ \Illuminate\Support\Number::format($eco['dom']) }}</dd></div>
                            <div><dt>{{ __('Requests') }}</dt><dd>{{ \Illuminate\Support\Number::format($eco['requests']) }}</dd></div>
                            <div><dt>{{ __('Page weight') }}</dt><dd>{{ __(':value MB', ['value' => \Illuminate\Support\Number::format($eco['size'], 2)]) }}</dd></div>
                            <div><dt>{{ __('Water per visit') }}</dt><dd>{{ __(':value cl', ['value' => \Illuminate\Support\Number::format($eco['water'], 2)]) }}</dd></div>
                            <div><dt>{{ __('Greenhouse gases per visit') }}</dt><dd>{{ __(':value g CO₂e', ['value' => \Illuminate\Support\Number::format($eco['gas'], 2)]) }}</dd></div>
                        </dl>
                    @elseif ($points !== [])
                        <ul class="points">
                            @foreach ($points as $rule)<li>{{ $rule['title'] }}</li>@endforeach
                        </ul>
                        @if ($more > 0)<p class="more-points"><strong>{{ __('Other points can be improved.') }}</strong> {{ __('Let’s review them together') }} : <a href="{{ $bookingUrl }}">{{ $bookingUrl }}</a></p>@endif
                    @else
                        <p class="muted">{{ __('Nothing to fix here: well done.') }}</p>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    <section class="cta">
        <div>
            <h2>{{ __('Need help to improve the quality of your website?') }}</h2>
            <p>{{ __('Let’s talk for free for 30 minutes about your project, to find your priorities and define an action plan.') }}</p>
            <a class="cta__link" href="{{ $bookingUrl }}">{{ __('Book an appointment') }}</a>
            <p class="note" style="color:#fff">{{ $bookingUrl }}</p>
        </div>
        <img class="cta__mark" src="{{ $mark }}" alt="">
    </section>
</main>
</body>
</html>
