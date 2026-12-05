{{-- Side panel sliding from the right (filters, details). Same events as the modal: $dispatch('modal:open', 'name') / 'modal:close'. Optional slot "footer" stays at the bottom. --}}
@props(['name', 'title' => null])
<div class="drawer" x-data="modal('{{ $name }}')" x-cloak x-show="open"
     x-on:modal:open.window="show($event)" x-on:modal:close.window="hide($event)" x-on:keydown.escape.window="close"
     role="dialog" aria-modal="true" aria-labelledby="drawer-{{ $name }}">
    <div class="drawer__backdrop" x-on:click="close"></div>
    <div class="drawer__panel" x-trap.noscroll="open">
        <header class="drawer__head">
            <h2 class="drawer__title" id="drawer-{{ $name }}">{{ $title }}</h2>
            <button type="button" class="icon-btn icon-btn--square" x-on:click="close" aria-label="{{ __('Close') }}"><x-ui::icon name="x-mark" /></button>
        </header>
        <div class="drawer__body">{{ $slot }}</div>
        @isset($footer)<footer class="drawer__foot">{{ $footer }}</footer>@endisset
    </div>
</div>
