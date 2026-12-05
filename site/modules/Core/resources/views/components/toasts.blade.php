@persist('toasts')
<div class="toasts" x-data="toasts" x-on:toast.window="push($event)" aria-live="polite" aria-atomic="false" data-lost="{{ __('Connection lost: your last change may not be saved.') }}">
    <template x-for="item in items" :key="item.id">
        <div class="toast" :class="'toast--' + item.type" role="status">
            <img class="toast__mascot" src="{{ \Modules\Core\Support\Assets::url('core', 'img/xiahdeh-mark.png') }}" alt="" width="36" height="36">
            <span class="toast__text" x-text="item.message"></span>
            <button type="button" class="toast__undo" x-show="item.undo" x-cloak x-bind:data-toast="item.id" x-on:click="undo">{{ __('Undo') }}</button>
        </div>
    </template>
</div>
@endpersist
@if (session('toast'))
    <div x-data="flash" data-message="{{ session('toast') }}" data-type="{{ session('toast_type', 'success') }}" hidden></div>
@endif
