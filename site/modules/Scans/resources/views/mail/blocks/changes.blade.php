@php
    use Modules\Scans\Domain\Support\ChartSeries;
    use Modules\Scans\Domain\Support\MailBlock;

    $labels = collect(ChartSeries::all())->pluck('label', 'key');
    $moves = collect(ChartSeries::PILLARS)->flatten()
        ->map(fn (string $key) => ['label' => $labels[$key], 'delta' => MailBlock::delta($scores[$key] ?? null, $previous[$key] ?? null), 'score' => $scores[$key] ?? null])
        ->filter(fn (array $move) => $move['delta'] !== null && $move['delta']['value'] !== 0)
        ->sortByDesc(fn (array $move) => abs($move['delta']['value']))
        ->values();
@endphp
<p style="margin:20px 0 6px;font-size:16px;"><strong>{{ __('What changed') }}</strong></p>
@if ($moves->isEmpty())
<p style="margin:0;font-size:15px;line-height:1.5;">{{ __('No change since the previous analysis.') }}</p>
@else
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;line-height:1.4;">
@foreach ($moves as $move)
<tr>
<td style="padding:6px 0;border-bottom:1px solid #e6e6dc;">{{ $move['label'] }}</td>
<td align="right" style="padding:6px 0;border-bottom:1px solid #e6e6dc;color:#546175;">{{ $move['score'] }}/100</td>
<td align="right" width="70" style="padding:6px 0 6px 10px;border-bottom:1px solid #e6e6dc;color:{{ $move['delta']['color'] }};font-weight:700;">{{ $move['delta']['arrow'] }} {{ $move['delta']['text'] }}</td>
</tr>
@endforeach
</table>
@endif
