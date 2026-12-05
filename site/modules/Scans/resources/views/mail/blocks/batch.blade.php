@php
    use Modules\Scans\Domain\Support\Grade;
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0;font-size:15px;line-height:1.4;">
@foreach ($rows as $row)
@php $letter = $row['status'] === 'done' ? Grade::letter($row['quality']) : null; @endphp
<tr>
<td width="44" style="padding:10px 0;border-bottom:1px solid #e6e6dc;"><span style="display:inline-block;width:36px;height:36px;border-radius:8px;background:{{ Grade::color($letter) }};color:#ffffff;font-size:20px;font-weight:700;line-height:36px;text-align:center;">{{ $letter ?? '–' }}</span></td>
<td style="padding:10px 0 10px 12px;border-bottom:1px solid #e6e6dc;word-break:break-all;"><strong>{{ $row['host'] }}</strong><br><span style="font-size:13px;color:#546175;">{{ $row['status'] === 'done' ? ($row['quality'] ?? '–').'/100' : __('Analysis could not be completed') }}</span></td>
<td align="right" style="padding:10px 0 10px 10px;border-bottom:1px solid #e6e6dc;white-space:nowrap;">@if ($row['status'] === 'done')<a href="{{ $row['link'] }}" style="color:#117db0;font-weight:700;">{{ __('See the full report') }}</a>@endif</td>
</tr>
@endforeach
</table>
