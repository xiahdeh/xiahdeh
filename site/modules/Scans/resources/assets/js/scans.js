/* Scans module. Alpine components are registered with Alpine.data() so they work with the CSP-safe build. */
document.addEventListener('alpine:init', () => {
    // The side panel of a rule is shown by Livewire (it only exists while a rule is open): Alpine keeps the focus inside
    // it and closes it with Escape through the Livewire component.
    Alpine.data('ruleDrawer', () => ({
        active: true,
        close() { this.$wire.closeRule(); },
    }));

    // The progress chart: a point opens a small box with the scores of that analysis (the boxes are written by the server).
    // Keyboard: one tab stop for the whole row of points (the current analysis, else the last one); Left/Right (Home/End) move
    // between the points and, when a box is open, open the box of the point reached. Escape or a click elsewhere closes it.
    Alpine.data('evolutionChart', () => ({
        openId: '',
        init() {
            const hits = this.hits();
            const start = hits.find((hit) => hit.hasAttribute('data-current')) || hits[hits.length - 1];
            hits.forEach((hit) => hit.setAttribute('tabindex', hit === start ? '0' : '-1'));
        },
        hits() { return Array.from(this.$root.querySelectorAll('.scans__chart-hit')); },
        toggle(event) {
            const id = event.currentTarget.dataset.tip;
            this.openId = this.openId === id ? '' : id;
            this.sync();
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
        // "Show all" / "Hide all" above the legend.
        setAllSeries(event) {
            const show = event.currentTarget.dataset.all === 'show';
            this.$root.querySelectorAll('.scans__legend-btn').forEach((button) => this.showSeries(button, show));
        },
        showSeries(button, show) {
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            this.$root.querySelectorAll('.scans__chart-line--' + button.dataset.series).forEach((line) => line.classList.toggle('is-off', !show));
        },
        close() {
            if (this.openId !== '') {
                this.openId = '';
                this.sync();
            }
        },
        // The box is centred on its point, then pushed back inside the chart: it never goes past the edge of the window.
        place(tip) {
            const room = this.$root.querySelector('.scans__chart-plot').clientWidth;
            const width = tip.offsetWidth;
            const left = Math.max(0, Math.min(room - width, (parseFloat(tip.dataset.x) / 100) * room - width / 2));
            tip.style.left = left + 'px';
            tip.style.setProperty('--tx', '0px');
        },
        sync() {
            this.$root.querySelectorAll('.scans__tip').forEach((tip) => {
                tip.hidden = tip.id !== this.openId;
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
