@php
    use Modules\Core\Support\Format;
    use Modules\Scans\Domain\Support\HistoryImage;
    use Modules\Scans\Domain\Support\MailBlock;

    $description = collect(array_slice(array_values($history), -HistoryImage::MAX_POINTS))->map(fn ($p) => Format::date(Format::moment((int) $p['finishedAt']), 'j M Y').': '.($p['scores']['quality'] ?? '–'))->implode(' · ');
@endphp
<p style="margin:20px 0 6px;font-size:16px;"><strong>{{ __('Analysis history') }}</strong></p>
<img src="cid:{{ MailBlock::HISTORY_CID }}" width="{{ HistoryImage::WIDTH }}" alt="{{ __('Quality of the analyses of this address over time') }}: {{ $description }}" style="display:block;width:100%;max-width:{{ HistoryImage::WIDTH }}px;height:auto;margin:0 auto 8px;">
