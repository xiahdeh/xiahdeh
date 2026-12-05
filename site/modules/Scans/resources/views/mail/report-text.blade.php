{{-- Plain text: no HTML escaping, a quote must stay a quote. --}}
{!! $failed ? __('Your analysis of :host could not be completed', ['host' => $host]) : __('Your analysis of :host is ready', ['host' => $host]) !!}

@if ($meta){!! $meta !!}
@endif

@if ($failed)
{!! __('The analysis did not succeed this time. Nothing is wrong with your request: you can start it again.') !!}
@else
{!! __('Overall quality') !!} : {!! \Modules\Scans\Domain\Support\Grade::letter($scores['quality'] ?? null) ?? '–' !!} ({!! $scores['quality'] ?? '–' !!}%)

{!! \Modules\Scans\Domain\Support\Grade::verdict($scores['quality'] ?? null) !!}

{!! __('Analysis details') !!} :
@foreach (\Modules\Scans\Domain\Support\ChartSeries::all() as $series)
@if ($series['key'] !== 'quality')
{!! $series['label'] !!} : {!! $scores[$series['key']] ?? '–' !!}% {!! \Modules\Scans\Domain\Support\Grade::letter($scores[$series['key']] ?? null) !!}
@endif
@endforeach
@if (count($history) > 1)

{!! __('Analysis history') !!} :
@foreach (array_slice($history, -\Modules\Scans\Domain\Support\HistoryImage::MAX_POINTS) as $point)
{!! \Modules\Core\Support\Format::date(\Modules\Core\Support\Format::moment((int) $point['finishedAt']), 'j M Y') !!} : {!! $point['scores']['quality'] ?? '–' !!}%
@endforeach
@endif
@if ($plan)

@include('scans::mail.plan-text', ['plan' => $plan])
@endif
@endif

{!! $failed ? __('Start a new analysis') : __('See the full report') !!} : {!! $link !!}
@if ($pdf !== null)
{!! __('The report is also attached to this e-mail as a PDF.') !!}
@endif
@unless ($failed)

{!! __('Need help to improve the quality of your website?') !!}
{!! __('Let’s talk for free for 30 minutes about your project, to find your priorities and define an action plan.') !!}
{!! __('Book an appointment') !!} : {!! \Modules\Scans\Domain\Support\ReportSettings::bookingUrl() !!}
@endunless

{!! __('You receive this e-mail because you asked for the analysis of :host on :site. We use your address for this report only.', ['host' => $host, 'site' => parse_url((string) config('xiahdeh.site_url'), PHP_URL_HOST)]) !!}
{!! __('A question? Write to :email.', ['email' => config('xiahdeh.support_email')]) !!}
