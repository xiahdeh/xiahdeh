@php
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\MailBlock;

    $quality = $scores['quality'] ?? null;
    $letter = Grade::letter($quality);
    $delta = MailBlock::delta($quality, $previous['quality'] ?? null);
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 4px;">
<tr>
<td style="width:72px;height:72px;background:{{ Grade::color($letter) }};border-radius:14px;text-align:center;color:#ffffff;font-size:44px;font-weight:700;line-height:72px;">{{ $letter ?? '–' }}</td>
<td style="padding-left:16px;font-size:16px;line-height:1.4;">
<strong style="font-size:18px;">{{ __('Overall quality') }}</strong><br>
{{ $quality !== null ? $quality.'/100' : '' }}
@if ($delta)<span style="color:{{ $delta['color'] }};font-weight:700;"> {{ $delta['arrow'] }} {{ $delta['text'] }}</span>@endif
</td>
</tr>
</table>
