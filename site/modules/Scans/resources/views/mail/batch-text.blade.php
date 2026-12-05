{{-- Plain text: no HTML escaping, a quote must stay a quote. --}}
{!! __('Your :count analyses are finished', ['count' => $count]) !!}

@foreach ($rows as $row)
{!! $row['host'] !!} : {!! $row['status'] === 'done' ? ($row['quality'] ?? '–').'/100' : __('Analysis could not be completed') !!}
{!! $row['link'] !!}

@endforeach
{!! __('You receive this e-mail because your address was given as a recipient of these analyses.') !!}
{!! __('A question? Write to :email.', ['email' => config('xiahdeh.support_email')]) !!}
