@php use Modules\Scans\Domain\Support\Grade; @endphp
<p style="margin:24px 0 6px;font-size:16px;"><strong>{{ __('Action plan') }}</strong></p>
<p style="margin:0 0 10px;font-size:15px;line-height:1.5;">{{ $plan['summary'] }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
@foreach ($plan['points'] as $point)
<tr>
<td width="44" valign="top" style="padding:0 0 14px;"><span style="display:inline-block;width:32px;height:32px;border-radius:16px;background:{{ Grade::color($point['letter']) }};color:#ffffff;font-weight:700;line-height:32px;text-align:center;">{{ $point['rank'] }}</span></td>
<td valign="top" style="padding:0 0 14px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6e6dc;border-left:4px solid {{ Grade::color($point['letter']) }};border-radius:8px;">
<tr><td style="padding:10px 12px;font-size:15px;line-height:1.5;">
<strong>{{ $point['label'] }}</strong> <span style="display:inline-block;margin-left:6px;padding:1px 8px;border-radius:6px;background:{{ Grade::color($point['letter']) }};color:#ffffff;font-size:13px;font-weight:700;">{{ $point['letter'] }}@if ($point['score'] !== null) • {{ $point['score'] }}%@endif</span><br>
<span style="color:#546175;">{{ $point['text'] }}</span>
@foreach ($point['subs'] as $sub)
@php $subLetter = Grade::letter($sub['score']); @endphp
<div style="margin-top:10px;padding-top:8px;border-top:1px solid #e6e6dc;">
<strong>{{ $sub['label'] }}</strong> <span style="display:inline-block;margin-left:6px;padding:1px 8px;border-radius:6px;background:{{ Grade::color($subLetter) }};color:#ffffff;font-size:12px;">{{ $subLetter ?? '–' }}@if ($sub['score'] !== null) • {{ $sub['score'] }}%@endif</span>
@foreach ($sub['tools'] as $tool)
<div style="margin-top:6px;font-size:13px;color:#546175;">{{ $tool['name'] }}</div>
@foreach ($tool['rules'] as $rule)
<div style="margin-top:4px;"><span style="display:inline-block;padding:2px 8px;border:1px solid #e6e6dc;border-radius:6px;background:#f2f7ff;font-size:13px;line-height:1.4;">{{ $rule }}</span></div>
@endforeach
@endforeach
</div>
@endforeach
</td></tr>
</table>
</td>
</tr>
@endforeach
</table>
