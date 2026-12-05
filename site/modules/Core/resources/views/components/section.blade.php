{{-- Header of a page made of tabs that modules fill (Settings, Administration): title, extra buttons contributed to the slot "section.<group>.actions", then the tabs. --}}
@props(['title', 'subtitle' => null, 'group'])
<div class="page__head">
    <div class="page__title">
        <h1>{{ $title }}</h1>
        @if ($subtitle)<p class="page__subtitle">{{ $subtitle }}</p>@endif
    </div>
    <div class="row"><x-ui::zone :name="'section.'.$group.'.actions'" /></div>
</div>
<x-ui::tabs :group="$group" />
