{{-- The tags of an analysis (see ScanTags): small chips with an icon, each read by screen readers as "label: value". --}}
@props(['tags'])
<ul {{ $attributes->class('scans__tags') }}>
    @foreach ($tags as $tag)
        <li class="scans__chip">
            <x-ui::icon :name="$tag['icon']" />
            <span class="sr-only">{{ $tag['label'] }} :</span>
            <span>{{ $tag['text'] }}</span>
        </li>
    @endforeach
</ul>