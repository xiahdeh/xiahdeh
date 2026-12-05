<x-mail::message :preheader="$preheader">
# {{ __('Your :count analyses are finished', ['count' => $count]) }}

{!! $listBlock !!}

<span style="font-size:12px;color:#546175;">{{ __('You receive this e-mail because your address was given as a recipient of these analyses.') }} {{ __('A question? Write to :email.', ['email' => config('xiahdeh.support_email')]) }}</span>
</x-mail::message>
