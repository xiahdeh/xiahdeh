<x-mail::message :preheader="$preheader">
# {{ __('Your sign-in code') }}

{{ __('Enter this code to finish signing in:') }}

<p style="margin:24px 0;text-align:center;font-size:34px;font-weight:700;letter-spacing:8px;">{{ $code }}</p>

{{ trans_choice('The code is valid for :count minute.|The code is valid for :count minutes.', $minutes) }}
{{ __('If you did not try to sign in, ignore this e-mail and consider changing your password.') }}
</x-mail::message>
