/* Scans module. Alpine components are registered with Alpine.data() so they work with the CSP-safe build. */
document.addEventListener('alpine:init', () => {
    // The side panel of a rule is shown by Livewire (it only exists while a rule is open): Alpine keeps the focus inside
    // it and closes it with Escape through the Livewire component.
    Alpine.data('ruleDrawer', () => ({
        active: true,
        close() { this.$wire.closeRule(); },
    }));

    // The full-screen sheet of a sub-pillar is shown by Livewire as well. Escape closes it, unless a rule panel is open over it: that one
    // takes the key first (its own handler runs after this one, so the sheet only has to leave it alone).
    Alpine.data('sectionSheet', () => ({
        active: true,
        close() {
            if (document.querySelector('.scans__drawer')) { return; }
            this.$wire.closeSection();
        },
    }));

    // The period of the progress chart: "Customize" opens a floating box with the two dates (the select stays where it is).
    Alpine.data('rangePop', () => ({
        open: false,
        get closed() { return !this.open; },
        // The select is not bound to the page: the period goes to Livewire here. "Customize" only opens the dates when it is already the period (the select goes back to its placeholder to be pickable again).
        selected(event) {
            const select = event.target;
            const value = select.value;
            this.open = value === 'custom';
            if (value !== 'custom' || !select.querySelector('option[value=""]')) {
                this.$wire.set('range', value);
            }
            if (value === 'custom') {
                select.value = select.querySelector('option[value=""]') ? '' : 'custom';
            }
        },
        toggle() { this.open = !this.open; },
        close() { this.open = false; },
        away(event) {
            if (!event.target.closest('[data-range-toggle]')) {
                this.open = false;
            }
        },
    }));

    // The web chart of the analysis: a click (or a tap) on a point or on a name opens a small box with its score above the point, another click on
    // the same one, a click elsewhere or Escape closes it. The box is kept inside the chart so that it never leaves the card.
    Alpine.data('radarTip', () => ({
        current: null,
        toggle(event) {
            const axis = event.target.closest('[data-label]');
            if (!axis || axis === this.current) {
                this.close();
                return;
            }
            this.close();
            this.current = axis;
            axis.classList.add('is-open');
            const tip = this.$refs.tip;
            this.$refs.name.textContent = axis.dataset.label;
            this.$refs.score.textContent = axis.dataset.score;
            this.$refs.score.style.color = 'var(--grade-' + axis.dataset.tone + ')';
            tip.hidden = false;
            const box = this.$root.getBoundingClientRect();
            const point = axis.querySelector('.scans__radar-pt').getBoundingClientRect();
            const half = tip.offsetWidth / 2;
            tip.style.left = Math.max(half, Math.min(box.width - half, point.left + point.width / 2 - box.left)) + 'px';
            tip.style.top = (point.top - box.top) + 'px';
        },
        close() {
            this.current?.classList.remove('is-open');
            this.current = null;
            this.$refs.tip.hidden = true;
        },
    }));

    // The progress chart: a point opens a small box with the scores of that analysis (the boxes are written by the server). A mouse
    // over a point only peeks (the box lets the pointer through and goes away with it); a click, Enter or a touch pins it open.
    // Keyboard: one tab stop for the whole row of points (the current analysis, else the last one); Left/Right (Home/End) move
    // between the points and, when a box is open, open the box of the point reached. Escape or a click elsewhere closes it.
    Alpine.data('evolutionChart', () => ({
        openId: '',
        pinned: false,
        // "Show all" / "Hide all" are greyed out when there is nothing left to show / to hide (counted from the legend, so it also holds on load).
        shown: 0,
        total: 0,
        get showAllOff() { return this.shown === this.total; },
        get hideAllOff() { return this.shown === 0; },
        init() {
            this.recount();
            new MutationObserver(() => this.recount()).observe(this.$root, { attributes: true, subtree: true, attributeFilter: ['aria-pressed'] });
            const hits = this.hits();
            const start = hits.find((hit) => hit.hasAttribute('data-current')) || hits[hits.length - 1];
            hits.forEach((hit) => hit.setAttribute('tabindex', hit === start ? '0' : '-1'));
        },
        hits() { return Array.from(this.$root.querySelectorAll('.scans__chart-hit')); },
        toggle(event) {
            const id = event.currentTarget.dataset.tip;
            if (this.openId === id && this.pinned) {
                this.close();
                return;
            }
            this.openId = id;
            this.pinned = true;
            this.sync();
        },
        peek(event) {
            if (event.pointerType !== 'mouse' || this.pinned) {
                return;
            }
            this.openId = event.currentTarget.dataset.tip;
            this.sync();
        },
        unpeek(event) {
            if (event.pointerType === 'mouse' && !this.pinned) {
                this.close();
            }
        },
        // A click anywhere in the chart that is not a point or a box (the plot, the axes, the legend gaps) closes the box.
        clickAway(event) {
            if (!event.target.closest('.scans__chart-hit, .scans__tip, button, a')) {
                this.close();
            }
        },
        moveTo(event, index) {
            const hits = this.hits();
            const target = hits[Math.max(0, Math.min(hits.length - 1, index))];
            if (!target) {
                return;
            }
            event.preventDefault();
            hits.forEach((hit) => hit.setAttribute('tabindex', hit === target ? '0' : '-1'));
            target.focus();
            if (this.openId !== '') {
                this.openId = target.dataset.tip;
                this.pinned = true;
                this.sync();
            }
        },
        previous(event) { this.moveTo(event, this.hits().indexOf(event.currentTarget) - 1); },
        next(event) { this.moveTo(event, this.hits().indexOf(event.currentTarget) + 1); },
        // The arrows of an open box: the previous / next analysis, for touch screens that have no arrow keys.
        step(direction) {
            const hits = this.hits();
            const target = hits[hits.findIndex((hit) => hit.dataset.tip === this.openId) + direction];
            if (!target) {
                return;
            }
            hits.forEach((hit) => hit.setAttribute('tabindex', hit === target ? '0' : '-1'));
            this.openId = target.dataset.tip;
            this.pinned = true;
            this.sync();
        },
        tipPrevious() { this.step(-1); },
        tipNext() { this.step(1); },
        first(event) { this.moveTo(event, 0); },
        last(event) { this.moveTo(event, this.hits().length - 1); },
        // A legend entry shows or hides the line of its series (the points stay: they mark the analyses).
        toggleSeries(event) {
            const button = event.currentTarget;
            this.showSeries(button, button.getAttribute('aria-pressed') !== 'true');
        },
        // Pointing at a legend entry (mouse or keyboard, not a touch) lights its line and dims the others.
        highlight(event) {
            const button = event.currentTarget;
            if ((event.pointerType && event.pointerType !== 'mouse') || (event.type === 'focusin' && !button.matches(':focus-visible'))) {
                return;
            }
            this.$root.classList.add('is-focus');
            this.$root.querySelectorAll('.scans__chart-line').forEach((line) => line.classList.toggle('is-lit', line.classList.contains('scans__chart-line--' + button.dataset.series)));
        },
        unhighlight() {
            this.$root.classList.remove('is-focus');
            this.$root.querySelectorAll('.scans__chart-line.is-lit').forEach((line) => line.classList.remove('is-lit'));
        },
        // "Show all" / "Hide all" above the legend.
        setAllSeries(event) {
            const show = event.currentTarget.dataset.all === 'show';
            this.$root.querySelectorAll('.scans__legend-btn').forEach((button) => this.showSeries(button, show));
        },
        recount() {
            const buttons = Array.from(this.$root.querySelectorAll('.scans__legend-btn'));
            this.total = buttons.length;
            this.shown = buttons.filter((button) => button.getAttribute('aria-pressed') === 'true').length;
        },
        showSeries(button, show) {
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            this.$root.querySelectorAll('.scans__chart-line--' + button.dataset.series).forEach((line) => line.classList.toggle('is-off', !show));
        },
        close() {
            if (this.openId !== '') {
                this.openId = '';
                this.pinned = false;
                this.sync();
            }
        },
        // The box floats over the chart just under the overall-quality point it belongs to (so that point stays visible). On a wide screen it sits
        // under the point, its arrow pointing at it (kept inside the chart); on tablet and phone it stays centred (by CSS).
        place(tip) {
            const hit = this.hits().find((item) => item.dataset.tip === tip.id);
            const plot = this.$root.querySelector('.scans__chart-plot').getBoundingClientRect();
            const point = hit.getBoundingClientRect();
            tip.style.top = Math.round(point.bottom - plot.top + 4) + 'px';
            if (!window.matchMedia('(min-width: 992px)').matches) {
                tip.style.left = '';
                tip.style.transform = '';
                tip.style.removeProperty('--arrow-x');
                return;
            }
            const x = point.left + point.width / 2 - plot.left;
            const left = Math.max(4, Math.min(x - tip.offsetWidth / 2, plot.width - tip.offsetWidth - 4));
            tip.style.left = Math.round(left) + 'px';
            tip.style.transform = 'none';
            tip.style.setProperty('--arrow-x', Math.round(x - left) + 'px');
        },
        sync() {
            this.$root.querySelectorAll('.scans__tip').forEach((tip) => {
                tip.hidden = tip.id !== this.openId;
                tip.classList.toggle('is-peek', !this.pinned);
                if (!tip.hidden) {
                    this.place(tip);
                    const index = this.hits().findIndex((hit) => hit.dataset.tip === this.openId);
                    tip.querySelector('[data-step="-1"]').disabled = index <= 0;
                    tip.querySelector('[data-step="1"]').disabled = index >= this.hits().length - 1;
                }
            });
            this.$root.querySelectorAll('.scans__chart-hit').forEach((hit) => hit.setAttribute('aria-expanded', hit.dataset.tip === this.openId ? 'true' : 'false'));
        },
    }));
});
