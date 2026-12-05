{{-- The header card of an analysis: the address, the tags, and the actions on its right. --}}
@props(['scan', 'tags'])
<x-ui::card class="scans__header">
    <div class="scans__header-main">
        <h1>{{ $scan['host'] ?? __('Scan') }}</h1>
        @isset($scan['url'])<p class="scans__header-url"><a href="{{ $scan['url'] }}" target="_blank" rel="noopener noreferrer">{{ $scan['url'] }}</a></p>@endisset
        <x-scans::scan-tags :tags="$tags" />
    </div>
    @isset($actions)<div class="scans__header-actions">{{ $actions }}</div>@endisset
</x-ui::card>