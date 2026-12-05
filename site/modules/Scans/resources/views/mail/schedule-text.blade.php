{{-- Plain text: no HTML escaping, a quote must stay a quote. --}}
@php
    use Modules\Scans\Domain\Support\ChartSeries;
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\MailBlock;

    $labels = collect(ChartSeries::all())->pluck('label', 'key');
    $line = function (string $key) use ($scores, $previous, $labels) {
        $delta = MailBlock::delta($scores[$key] ?? null, $previous[$key] ?? null);

        return $labels[$key].' : '.($scores[$key] ?? '–').'% '.Grade::letter($scores[$key] ?? null).($delta ? ' ('.$delta['text'].')' : '');
    };
@endphp
{!! __('Follow-up of :host', ['host' => $host]) !!}

@if ($meta){!! $meta !!}

@endif
@foreach (array_merge(['quality'], array_keys(ChartSeries::PILLARS)) as $key)
{!! $line($key) !!}
@endforeach

{!! $verdict !!}
@if ($previous === null)

{!! __('First analysis of this address: the next ones will show how it evolves.') !!}
@endif
@if (count($history) > 1)

{!! __('Analysis history') !!} :
@foreach (array_slice($history, -\Modules\Scans\Domain\Support\HistoryImage::MAX_POINTS) as $point)
{!! \Modules\Core\Support\Format::date(\Modules\Core\Support\Format::moment((int) $point['finishedAt']), 'j M Y') !!} : {!! $point['scores']['quality'] ?? '–' !!}%
@endforeach
@endif
@if ($plan)

@include('scans::mail.plan-text', ['plan' => $plan])
@endif

{!! __('See the full report') !!} : {!! $link !!}

{!! __('You receive this follow-up because you are a recipient of the scheduled analysis of :host.', ['host' => $host]) !!}
{!! __('A question? Write to :email.', ['email' => config('xiahdeh.support_email')]) !!}
