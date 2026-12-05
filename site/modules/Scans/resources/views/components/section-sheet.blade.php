{{-- A full-screen sheet (a modal): the sub-pillar being looked at, with its grade. Livewire shows it while a sub-pillar is open; the cross and Escape close it (Escape closes the rule panel first, when one is open over it). --}}
@props(['title', 'score' => null])
<div class="drawer scans__sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-title" x-data="sectionSheet" x-on:keydown.escape.window="close">
    <div class="drawer__panel" x-trap.noscroll="active">
        <header class="drawer__head">
            <div class="scans__drawer-title">
                <h2 class="drawer__title" id="sheet-title">{{ $title }}</h2>
                <x-scans::grade-tag :score="$score" />
            </div>
            <button type="button" class="icon-btn icon-btn--square" wire:click="closeSection" aria-label="{{ __('Close') }}"><x-ui::icon name="x-mark" /></button>
        </header>
        <div class="drawer__body">{{ $slot }}</div>
    </div>
</div>
