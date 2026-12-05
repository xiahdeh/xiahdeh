{{-- Professional identity: photo (or initials), name, agency / network. Same brick everywhere (catalogue, bubble, brain, xiahdeh, messages). --}}
@props(['name', 'src' => null, 'meta' => null, 'size' => null])
<div {{ $attributes->class('pro') }}>
    <x-ui::avatar :name="$name" :src="$src" :size="$size" />
    <div>
        <div class="pro__name">{{ $name }}</div>
        @if ($meta)<div class="pro__meta">{{ $meta }}</div>@endif
    </div>
</div>
