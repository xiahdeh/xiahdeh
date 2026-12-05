{{-- Plain text: no HTML escaping. --}}
{!! __('Enter this code to finish signing in:') !!}

{!! $code !!}

{!! trans_choice('The code is valid for :count minute.|The code is valid for :count minutes.', $minutes) !!}
{!! __('If you did not try to sign in, ignore this e-mail and consider changing your password.') !!}
