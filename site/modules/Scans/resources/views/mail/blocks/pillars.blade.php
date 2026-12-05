@php
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\MailBlock;

    $pillars = ['responsibility' => __('Responsibility'), 'performance' => __('Performance'), 'security' => __('Security')];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:12px 0;">
<tr>
@foreach ($pillars as $key => $label)
@php
    $score = $scores[$key] ?? null;
    $pillarLetter = Grade::letter($score);
    $delta = MailBlock::delta($score, $previous[$key] ?? null);
@endphp
<td align="center" valign="top" width="33%" style="padding:10px 4px;border:1px solid #e6e6dc;font-size:14px;line-height:1.4;">
<span style="display:inline-block;width:32px;height:32px;line-height:32px;border-radius:8px;background:{{ Grade::color($pillarLetter) }};color:#ffffff;font-weight:700;">{{ $pillarLetter ?? '–' }}</span><br>
{{ $label }}<br>
<span style="color:#546175;">{{ $score !== null ? $score.'/100' : '' }}</span>
@if ($delta)<br><span style="color:{{ $delta['color'] }};font-weight:700;">{{ $delta['arrow'] }} {{ $delta['text'] }}</span>@endif
</td>
@endforeach
</tr>
</table>
