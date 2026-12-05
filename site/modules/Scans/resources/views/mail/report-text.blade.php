{{-- Plain text: no HTML escaping, a quote must stay a quote. --}}
{!! $failed ? __('Your analysis of :host could not be completed', ['host' => $host]) : __('Your analysis of :host is ready', ['host' => $host]) !!}

@if ($meta){!! $meta !!}
@endif

@if ($failed)
{!! __('The analysis did not succeed this time. Nothing is wrong with your request: you can start it again.') !!}
@else
{!! __('Overall quality') !!} : {!! \Modules\Scans\Domain\Support\Grade::letter($scores['quality'] ?? null) ?? '–' !!} ({!! $scores['quality'] ?? '–' !!}/100)

{!! \Modules\Scans\Domain\Support\Grade::verdict($scores['quality'] ?? null) !!}
@if ($summary)
{!! $summary !!}
@endif
@if (count($actions))

{!! __('Your first actions') !!} :
@foreach (array_slice($actions, 0, 3) as $i => $action)
{!! $i + 1 !!}. {!! $action['title'] ?? '' !!} - {!! $action['why'] ?? '' !!}
@endforeach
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
