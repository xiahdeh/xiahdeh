<x-mail::message :preheader="$preheader">
# {{ __('Follow-up of :host', ['host' => \Modules\Core\Support\MailText::plain($host)]) }}

@if ($meta)
<span style="font-size:13px;color:#546175;">{{ $meta }}</span>

@endif
{!! $qualityBlock !!}

{!! $pillarsBlock !!}

**{{ $verdict }}**

@if ($previous === null)
{{ __('First analysis of this address: the next ones will show how it evolves.') }}

@endif
@if ($trendBlock)
{!! $trendBlock !!}

@endif
@if ($changesBlock)
{!! $changesBlock !!}

@endif
<x-mail::button :url="$link">
{{ __('See the full report') }}
</x-mail::button>

<span style="font-size:12px;color:#546175;">{{ __('You receive this follow-up because you are a recipient of the scheduled analysis of :host.', ['host' => $host]) }} {{ __('A question? Write to :email.', ['email' => config('xiahdeh.support_email')]) }}</span>
</x-mail::message>
