{{--
    The body of every notification e-mail (see XiahdehMailChannel): greeting, lines, the button, one signature.
    Adapted from the framework view of the same purpose.
--}}
<x-mail::message :preheader="$preheader ?? null" :manage-url="$manageUrl ?? null">
@if (! empty($greeting))
# {{ $greeting }}
@elseif (($level ?? null) === 'error')
# @lang('Whoops!')
@endif

@foreach ($introLines as $line)
{{ $line }}

@endforeach

@isset($actionText)
<?php
    $color = match ($level ?? null) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach

@if (! empty($automatic))
*{{ __('This message was sent automatically by the application.') }}*

@endif
@if (! empty($salutation))
{{ $salutation }}

@endif

@isset($actionText)
<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
