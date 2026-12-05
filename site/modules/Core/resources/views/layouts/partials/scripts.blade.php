{{-- Scripts closing the pages without the application menu. --}}
<x-ui::toasts />
<x-ui::announcer />

@livewireScripts
<script src="{{ \Modules\Core\Support\Assets::url('core', 'app.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer data-navigate-once></script>
@foreach (app(\Modules\Core\Module\ModuleRegistry::class)->loaded() as $__slug)
    @if (is_file(public_path("modules/{$__slug}/app.js")))<script src="{{ \Modules\Core\Support\Assets::url($__slug, 'app.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer data-navigate-once></script>@endif
@endforeach
@stack('scripts')
