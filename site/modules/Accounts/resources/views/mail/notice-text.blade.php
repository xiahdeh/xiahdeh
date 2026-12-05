{{-- Plain text: no HTML escaping. --}}
{!! $title !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($buttonUrl)
{!! $buttonLabel !!} : {!! $buttonUrl !!}

@endif
{!! $signature !!}
