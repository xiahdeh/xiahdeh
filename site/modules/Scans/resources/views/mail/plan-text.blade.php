{{-- The action plan and the details as plain text (no HTML escaping, a quote must stay a quote). --}}
{!! __('Action plan') !!} :
{!! $plan['summary'] !!}
@foreach ($plan['points'] as $point)

{!! $point['rank'] !!}. {!! $point['label'] !!} : {!! $point['letter'] !!}@if ($point['score'] !== null) ({!! $point['score'] !!}%)@endif

{!! $point['text'] !!}
@foreach ($point['subs'] as $sub)
  - {!! $sub['label'] !!} : {!! $sub['score'] ?? '–' !!}%
@foreach ($sub['tools'] as $tool)
      {!! $tool['name'] !!} :
@foreach ($tool['rules'] as $rule)
        * {!! $rule !!}
@endforeach
@endforeach
@endforeach
@endforeach
