{{-- Open with: <button x-data x-on:click="$dispatch('modal:open', 'name')"> or $this->dispatch('modal:open', 'name') from Livewire --}}
@props(['name', 'title' => null])
<div class="modal" x-data="modal('{{ $name }}')" x-cloak x-show="open"
     x-on:modal:open.window="show($event)" x-on:modal:close.window="hide($event)" x-on:keydown.escape.window="close"
     role="dialog" aria-modal="true" @if ($title) aria-labelledby="modal-{{ $name }}" @endif>
    <div class="modal__backdrop" x-on:click="close"></div>
    <div class="modal__panel" x-trap.noscroll="open">
        <button type="button" class="icon-btn icon-btn--sm modal__close" x-on:click="close" aria-label="{{ __('Close') }}"><x-ui::icon name="x-mark" /></button>
        @if ($title)<h2 class="modal__title" id="modal-{{ $name }}">{{ $title }}</h2>@endif
        {{ $slot }}
    </div>
</div>
