<x-mail::message :preheader="$preheader">
# {{ $title }}

@if ($meta)
<span style="font-size:13px;color:#546175;">{{ $meta }}</span>

@endif
@if ($failed)
{{ __('The analysis did not succeed this time. Nothing is wrong with your request: you can start it again.') }}

@else
{!! $qualityBlock !!}

{!! $pillarsBlock !!}

**{{ \Modules\Scans\Domain\Support\Grade::verdict($scores['quality'] ?? null) }}**

@if ($summary)
{{ \Modules\Core\Support\MailText::plain($summary) }}

@endif
@if ($actionsBlock)
{!! $actionsBlock !!}

@endif
@endif
<x-mail::button :url="$link">
{{ $failed ? __('Start a new analysis') : __('See the full report') }}
</x-mail::button>

@if ($pdf !== null)
{{ __('The report is also attached to this e-mail as a PDF.') }}

@endif
@unless ($failed)
{!! $bookingBlock !!}

@endunless
<span style="font-size:12px;color:#546175;">{{ __('You receive this e-mail because you asked for the analysis of :host on :site. We use your address for this report only.', ['host' => $host, 'site' => parse_url((string) config('xiahdeh.site_url'), PHP_URL_HOST)]) }} {{ __('A question? Write to :email.', ['email' => config('xiahdeh.support_email')]) }}</span>
</x-mail::message>
