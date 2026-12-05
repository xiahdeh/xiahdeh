<p style="margin:16px 0 0;font-size:16px;"><strong>{{ __('Your first actions') }}</strong></p>
<ol style="margin:8px 0 0;padding-left:20px;font-size:15px;line-height:1.5;">
@foreach (array_slice($actions, 0, 3) as $action)
<li style="margin-bottom:6px;"><strong>{{ $action['title'] ?? '' }}</strong> {{ $action['why'] ?? '' }}</li>
@endforeach
</ol>
