{{-- Screen reader announcements: the title of the page after each navigation, "Loading" while it loads (01-app.js). Kept across wire:navigate. --}}
@persist('announcer')
<div class="sr-only" role="status" aria-live="polite" aria-atomic="true" id="announcer" data-loading="{{ __('Loading…') }}"></div>
@endpersist
