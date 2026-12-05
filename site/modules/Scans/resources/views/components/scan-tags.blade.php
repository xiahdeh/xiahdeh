{{-- The tags of an analysis (see ScanTags): small chips (most with an icon), each read by screen readers as "label: value". --}}
@props(['tags'])
<ul {{ $attributes->class('scans__tags') }}>
    @foreach ($tags as $tag)
        <li @class(['scans__chip', 'scans__chip--grade' => isset($tag['tone'])]) @isset($tag['tone']) style="--tone: var(--grade-{{ $tag['tone'] }})" @endisset>
            @if ($tag['icon'])<x-ui::icon :name="$tag['icon']" />@endif
            <span class="sr-only">{{ $tag['label'] }} :</span>
            <span>{{ $tag['text'] }}</span>
        </li>
    @endforeach
</ul>