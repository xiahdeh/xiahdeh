@php
    use Modules\Scans\Domain\Support\ChartSeries;
    use Modules\Scans\Domain\Support\Grade;
    use Modules\Scans\Domain\Support\MailBlock;

    $labels = collect(ChartSeries::all())->pluck('label', 'key');
    $rows = [];
    foreach (ChartSeries::PILLARS as $pillar => $subs) {
        $rows[] = [$pillar, true];
        foreach ($subs as $sub) {
            $rows[] = [$sub, false];
        }
    }
@endphp
<p style="margin:20px 0 6px;font-size:16px;"><strong>{{ __('Analysis details') }}</strong></p>
<img src="cid:{{ MailBlock::RADAR_CID }}" width="{{ \Modules\Scans\Domain\Support\RadarImage::WIDTH }}" alt="" style="display:block;width:100%;max-width:{{ \Modules\Scans\Domain\Support\RadarImage::WIDTH }}px;height:auto;margin:0 auto 8px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;line-height:1.4;">
@foreach ($rows as [$key, $pillar])
@php
    $score = $scores[$key] ?? null;
    $letter = Grade::letter($score);
    $delta = MailBlock::delta($score, $previous[$key] ?? null);
@endphp
<tr>
<td style="padding:{{ $pillar ? '8px' : '5px' }} 0 {{ $pillar ? '8px' : '5px' }} {{ $pillar ? '0' : '18px' }};border-bottom:1px solid #e6e6dc;{{ $pillar ? 'font-weight:700;' : 'color:#546175;' }}">{{ $labels[$key] }}</td>
<td align="right" width="70" style="padding:4px 0;border-bottom:1px solid #e6e6dc;color:{{ $delta['color'] ?? '#546175' }};font-weight:700;white-space:nowrap;">@if ($delta){{ $delta['arrow'] }} {{ $delta['text'] }}@endif</td>
<td align="right" width="96" style="padding:4px 0;border-bottom:1px solid #e6e6dc;"><span style="display:inline-block;min-width:76px;padding:2px 8px;border-radius:6px;background:{{ Grade::color($letter) }};color:#ffffff;font-size:{{ $pillar ? '14px' : '13px' }};font-weight:{{ $pillar ? '700' : '400' }};text-align:center;">{{ $letter ?? '–' }}@if ($score !== null) • {{ $score }}%@endif</span></td>
</tr>
@endforeach
</table>
