/*
 * Core front-end behaviour. Plain JS, no build step.
 * Alpine components are registered with Alpine.data() so they also work with the
 * CSP-safe Alpine build (no inline expressions beyond property/method access).
 */
document.addEventListener('alpine:init', () => {
    // Dropdown menu (avatar menu, row actions)
    Alpine.data('dropdown', () => ({
        open: false,
        toggle() { this.open = !this.open; },
        close() { this.open = false; },
        // Escape closes the menu and gives the focus back to the button that opened it.
        escape() { if (this.open) { this.open = false; if (this.$refs.trigger) { this.$refs.trigger.focus(); } } },
    }));

    // The way back of a page: the previous page when there is one (the link is the fallback, e.g. after a direct visit).
    Alpine.data('historyBack', () => ({
        go() { if (window.history.length > 1) { window.history.back(); } else { window.location.href = this.$el.getAttribute('href'); } },
    }));

    // A sub-menu inside a menu (team, language): a button that unfolds its list.
    Alpine.data('submenu', () => ({
        open: false,
        toggle() { this.open = !this.open; },
    }));

    // Side menu: open or collapsed to icons. The state lives on <html data-sidenav> (set before the first paint) and in localStorage.
    Alpine.data('sidenav', () => ({
        expanded: true,
        mobileOpen: false,
        init() { this.expanded = document.documentElement.dataset.sidenav !== 'collapsed'; },
        // Under 992px the whole menu opens full screen from the burger button.
        get mobileClass() { return { 'is-open': this.mobileOpen }; },
        openMobile() { this.mobileOpen = true; document.body.style.overflow = 'hidden'; },
        closeMobile() { if (this.mobileOpen) { this.mobileOpen = false; document.body.style.overflow = ''; } },
        toggle() {
            this.expanded = !this.expanded;
            const state = this.expanded ? 'open' : 'collapsed';
            document.documentElement.dataset.sidenav = state;
            try { localStorage.setItem('xiahdeh:sidenav', state); } catch (e) { /* storage unavailable */ }
            // The cookie lets the server draw the next page already in the right state (no jump while navigating).
            document.cookie = 'xiahdeh_sidenav=' + state + '; path=/; max-age=31536000; samesite=lax';
        },
    }));

    // Modal driven by a named browser event: window.dispatchEvent(new CustomEvent('modal:open', {detail: 'name'}))
    Alpine.data('modal', (name) => ({
        open: false,
        name,
        show(event) { if (event.detail === this.name) { this.open = true; } },
        hide(event) { if (!event.detail || event.detail === this.name) { this.open = false; } },
        close() { this.open = false; },
    }));

    // A message kept in the session (after a redirect) becomes a toast once the page is ready.
    Alpine.data('flash', () => ({
        init() { this.$nextTick(() => this.$dispatch('toast', { message: this.$el.dataset.message, type: this.$el.dataset.type || 'success' })); },
    }));

    // Password field: the eye button shows or hides what is typed. Labels come from data attributes (translated by the server).
    Alpine.data('passwordToggle', () => ({
        shown: false,
        toggle() { this.shown = !this.shown; },
        get isShown() { return this.shown; },
        get isHidden() { return !this.shown; },
        get inputType() { return this.shown ? 'text' : 'password'; },
        get toggleLabel() { return this.shown ? this.$root.dataset.hide : this.$root.dataset.show; },
    }));

    // Toast center: Livewire components call $this->dispatch('toast', message: '...', type: 'success')
    Alpine.data('toasts', () => ({
        items: [],
        counter: 0,
        timers: {},
        // `duration` (ms) is optional: autosave confirmations are short. The same message is never stacked twice,
        // a repeat only restarts its timer (typing in ten fields does not pile up ten "Saved.").
        push(event) {
            const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
            const type = detail.type || 'success';
            const duration = Number(detail.duration) || 4500;
            const existing = this.items.find((t) => t.message === detail.message && t.type === type);
            const id = existing ? existing.id : ++this.counter;
            // `undo` = { component, property }: the toast offers to put the previous value back
            if (!existing) { this.items.push({ id, message: detail.message, type, undo: detail.undo || null }); } else { existing.undo = detail.undo || null; }
            clearTimeout(this.timers[id]);
            this.timers[id] = setTimeout(() => this.dismiss(id), type === 'error' ? Math.max(duration, 6000) : duration);
        },
        dismiss(id) { clearTimeout(this.timers[id]); this.items = this.items.filter((t) => t.id !== id); },
        // The "Undo" button: the component that saved is asked to put the previous value back (it answers with its own toast).
        undo(event) {
            // (the CSP build of Alpine takes no arguments in templates: the toast is found from the button)
            const item = this.items.find((t) => String(t.id) === event.currentTarget.dataset.toast);
            if (!item || !item.undo) { return; }
            // Livewire.find() returns the component's $wire: its server methods are called directly
            const wire = window.Livewire ? window.Livewire.find(item.undo.component) : null;
            if (wire) { wire.undoAutosave(item.undo.property); }
            this.dismiss(item.id);
        },
    }));

    // Dual range slider (price, surface). Drags move the fill instantly; the server is told
    // once the user pauses, so results refresh without a request per pixel.
    Alpine.data('rangeSlider', (min, max, step, from, to, name) => ({
        min, max, step, from, to, name, timer: null,
        get left() { return ((this.from - this.min) / (this.max - this.min)) * 100; },
        get right() { return 100 - ((this.to - this.min) / (this.max - this.min)) * 100; },
        get fillStyle() { return 'left:' + this.left + '%;right:' + this.right + '%'; },
        clampFrom() { if (Number(this.from) > Number(this.to)) { this.from = this.to; } this.commit(); },
        clampTo() { if (Number(this.to) < Number(this.from)) { this.to = this.from; } this.commit(); },
        commit() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.$wire.setRange(this.name, Number(this.from), Number(this.to)), 350);
        },
    }));

    // Copy-to-clipboard button
    Alpine.data('copy', (text) => ({
        copied: false,
        async run() {
            try { await navigator.clipboard.writeText(text); this.copied = true; setTimeout(() => { this.copied = false; }, 1800); } catch (e) { /* clipboard unavailable */ }
        },
    }));
});

// A request that never reached the server (offline, tunnel, server down): tell the member their last change
// may not be saved, instead of failing silently.
document.addEventListener('livewire:init', () => {
    Livewire.hook('request', ({ fail }) => {
        fail(({ status }) => {
            const box = document.querySelector('.toasts');
            if (status === 503 && box && box.dataset.lost) {
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: box.dataset.lost, type: 'error' } }));
            }
        });
    });
});

// A component asks to bring an element into view: $this->dispatch('scroll-to', id: 'credit-form'). Focus moves to its first field.
window.addEventListener('scroll-to', (event) => {
    const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
    const target = detail && detail.id ? document.getElementById(detail.id) : null;
    if (!target) { return; }
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    const field = target.querySelector('input, select, textarea');
    if (field) { field.focus({ preventScroll: true }); }
});

// Leaving the page while a field is still being edited: the field is left first, so it is saved (or refused, with its error)
// before the page goes. Covers links, the browser's back button and a reload.
const leaveField = () => {
    const el = document.activeElement;
    if (el && el.matches && el.matches('input, textarea, select') && el.closest('[wire\\:id]')) { el.blur(); }
};
document.addEventListener('click', (event) => { if (event.target.closest && event.target.closest('a[href]')) { leaveField(); } }, true);
document.addEventListener('livewire:navigate', leaveField);
window.addEventListener('beforeunload', leaveField);
window.addEventListener('pagehide', leaveField);

// Haptic-like feedback on native shells (Capacitor) and PWAs, ignored elsewhere.
document.addEventListener('click', (event) => {
    if (event.target.closest('.btn, .icon-btn, .pill') && navigator.vibrate) {
        navigator.vibrate(8);
    }
}, { passive: true });

// The side menu keeps its state (open / collapsed) from page to page: set it again after each navigation, whatever
// the new page's markup says.
document.addEventListener('livewire:navigated', () => {
    try { document.documentElement.dataset.sidenav = localStorage.getItem('xiahdeh:sidenav') === 'collapsed' ? 'collapsed' : 'open'; } catch (e) { /* keep the server's choice */ }
});
