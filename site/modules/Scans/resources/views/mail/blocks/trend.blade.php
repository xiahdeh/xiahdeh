@php
    use Modules\Core\Support\Format;
    use Modules\Scans\Domain\Support\Grade;

    $points = array_slice(array_values($history), -$max);
    $height = 96;
    $description = collect($points)->map(fn ($p) => Format::date(Format::moment((int) $p['finishedAt']), 'j M Y').': '.($p['scores']['quality'] ?? '–'))->implode(' · ');
@endphp
<p style="margin:20px 0 6px;font-size:16px;"><strong>{{ __('Progress over time') }}</strong></p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 4px;" aria-label="{{ __('Quality of the analyses of this address over time') }}">
<tr>
@foreach ($points as $i => $p)
@php
    $value = $p['scores']['quality'] ?? null;
    $bar = $value === null ? 0 : max(2, (int) round($height * $value / 100));
    $last = $i === count($points) - 1;
    $color = Grade::color(Grade::letter($value));
@endphp
<td align="center" valign="bottom" style="padding:0 3px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
<tr><td align="center" style="height:18px;font-size:12px;line-height:18px;color:#000000;{{ $last ? 'font-weight:700;' : '' }}">{{ $value ?? '–' }}</td></tr>
@if ($height - $bar > 0)<tr><td height="{{ $height - $bar }}" style="height:{{ $height - $bar }}px;font-size:0;line-height:0;">&#160;</td></tr>@endif
@if ($bar > 0)<tr><td height="{{ $bar }}" bgcolor="{{ $color }}" style="height:{{ $bar }}px;background:{{ $color }};font-size:0;line-height:0;border-radius:4px 4px 0 0;{{ $last ? '' : 'opacity:0.75;' }}">&#160;</td></tr>@endif
<tr><td align="center" style="height:20px;padding-top:4px;font-size:11px;line-height:14px;color:#546175;{{ $last ? 'font-weight:700;' : '' }}">{{ Format::date(Format::moment((int) $p['finishedAt']), 'j M') }}</td></tr>
</table>
</td>
@endforeach
</tr>
</table>
<p style="margin:0;font-size:12px;line-height:1.5;color:#546175;">{{ $description }}</p>
