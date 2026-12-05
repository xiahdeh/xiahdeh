{{-- The header card of an analysis: the way back on the left and the actions opposite on the same row, then the address (with the state of the analysis as a bubble, when `state`) and the tags. --}}
@props(['scan', 'tags', 'state' => false])
<x-ui::card class="scans__header">
    @isset($back)<div class="scans__header-back">{{ $back }}</div>@endisset
    <div class="scans__header-main">
        <h1 @class(['scans__header-title' => $state])>@if ($state)<x-scans::status-dot :scan="$scan" />@endif{{ $scan['host'] ?? __('Scan') }}</h1>
        @isset($scan['url'])<p class="scans__header-url"><a href="{{ $scan['url'] }}" target="_blank" rel="noopener noreferrer">{{ $scan['url'] }}</a></p>@endisset
        <x-scans::scan-tags :tags="$tags" />
    </div>
    @isset($actions)<div class="scans__header-actions">{{ $actions }}</div>@endisset
</x-ui::card>