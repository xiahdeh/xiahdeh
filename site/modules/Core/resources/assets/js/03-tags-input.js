/*
 * A field of tags: type or paste e-mail addresses (or site addresses), each one becomes a chip that can be removed.
 *   Enter, comma, semicolon, space or leaving the field turn what is typed into chips; pasting a list (a column of a sheet, a line of
 *   an e-mail header) is split into chips; Backspace in an empty field removes the last chip. What is valid is only a first filter
 *   (the server checks again): the value sent to the server is the chips, one per line, in a hidden field bound with wire:model.
 * Markup: components/tags-input.blade.php. Messages come from data-* attributes (already translated by the server).
 */
document.addEventListener('alpine:init', () => {
    const PATTERNS = {
        email: /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]{2,}$/,
        // A site address, with or without the scheme: at least a dot in the host part.
        url: /^(?:https?:\/\/)?[^\s\/@,;]+\.[^\s\/@,;]{2,}(?:[\/?#]\S*)?$/i,
    };

    Alpine.data('tagsInput', () => ({
        items: [],
        draft: '',
        kind: 'email',
        max: 10,
        message: '',
        announce: '',

        init() {
            const data = this.$el.dataset;
            this.kind = PATTERNS[data.kind] ? data.kind : 'email';
            this.max = parseInt(data.max || '10', 10);
            this.items = this.parse(data.initial || '').valid;
            this.write();
        },

        // What a text holds: the tokens that look right, and the others.
        parse(text) {
            const valid = [];
            const invalid = [];
            const seen = new Set(this.items.map((item) => item.toLowerCase()));
            for (const token of text.split(/[\s,;]+/).filter(Boolean)) {
                const key = token.toLowerCase();
                if (!PATTERNS[this.kind].test(token)) {
                    invalid.push(token);
                } else if (!seen.has(key)) {
                    seen.add(key);
                    valid.push(this.kind === 'email' ? key : token);
                }
            }
            return { valid, invalid };
        },

        commit() {
            if (this.draft.trim() === '') {
                this.draft = '';
                return;
            }
            const { valid, invalid } = this.parse(this.draft);
            const room = this.max - this.items.length;
            const accepted = valid.slice(0, Math.max(room, 0));
            this.items = this.items.concat(accepted);
            // What does not look right stays in the field, to be corrected.
            this.draft = invalid.join(' ');
            if (valid.length > accepted.length) {
                this.message = this.$el.dataset.tooMany;
            } else {
                this.message = invalid.length > 0 ? this.$el.dataset.invalid : '';
            }
            if (accepted.length > 0) {
                this.announce = this.$el.dataset.added.replace(':count', accepted.length);
                this.write();
            }
        },

        keydown(event) {
            if (['Enter', ',', ';', ' '].includes(event.key) && this.draft.trim() !== '') {
                event.preventDefault();
                this.commit();
            } else if (event.key === 'Backspace' && this.draft === '' && this.items.length > 0) {
                this.removeAt(this.items.length - 1);
            }
        },

        paste(event) {
            const text = (event.clipboardData || window.clipboardData).getData('text');
            if (/[\s,;]/.test(text.trim())) {
                event.preventDefault();
                this.draft = this.draft + ' ' + text;
                this.commit();
            }
        },

        remove(event) {
            this.removeAt(parseInt(event.currentTarget.dataset.index, 10));
            this.$refs.input.focus();
        },

        removeAt(index) {
            const [gone] = this.items.splice(index, 1);
            this.message = '';
            this.announce = this.$el.dataset.removed.replace(':item', gone);
            this.write();
        },

        // Phone keyboards do not send a usable key for the comma or the space: a separator typed at the end ends the entry.
        typed(event) {
            this.draft = event.target.value;
            this.message = '';
            if (/[,;\s]$/.test(this.draft) && this.draft.trim() !== '') {
                this.commit();
            }
        },

        focusInput() {
            this.$refs.input.focus();
        },

        get isFull() {
            return this.items.length >= this.max;
        },

        get hasItems() {
            return this.items.length > 0;
        },

        // Gives the chips to Livewire, one per line.
        write() {
            this.$refs.value.value = this.items.join('\n');
            this.$refs.value.dispatchEvent(new Event('input', { bubbles: true }));
        },
    }));
});
