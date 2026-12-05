<x-mail::message :preheader="$preheader">
# {{ \Modules\Core\Support\MailText::plain($title) }}

@foreach ($lines as $line)
{{ \Modules\Core\Support\MailText::plain($line) }}

@endforeach
@if ($buttonUrl)
<x-mail::button :url="$buttonUrl">
{{ \Modules\Core\Support\MailText::plain((string) $buttonLabel) }}
</x-mail::button>

@endif
{{ $signature }}
</x-mail::message>
