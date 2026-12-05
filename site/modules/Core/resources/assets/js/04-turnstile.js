/*
 * The Cloudflare Turnstile widget of a Livewire form (components/turnstile.blade.php). The script is loaded once, on demand, with the page's
 * CSP nonce, so it also works after a wire:navigate. Its answer is copied into the hidden field bound to the form (wire:model); the server
 * verifies it. The answer is single-use: the form asks for a new one (event "turnstile-reset") after every attempt.
 */
document.addEventListener('alpine:init', () => {
    let loading = null;
    const load = (nonce) => {
        loading ??= new Promise((resolve, reject) => {
            if (window.turnstile) {
                resolve();
                return;
            }
            const script = document.createElement('script');
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            script.async = true;
            script.nonce = nonce;
            script.onload = resolve;
            script.onerror = () => {
                loading = null;
                reject();
            };
            document.head.appendChild(script);
        });
        return loading;
    };

    Alpine.data('turnstile', () => ({
        widget: null,

        init() {
            const data = this.$el.dataset;
            load(data.nonce).then(() => {
                this.widget = window.turnstile.render(this.$refs.widget, {
                    sitekey: data.sitekey,
                    language: data.language,
                    callback: (token) => this.set(token),
                    'expired-callback': () => this.set(''),
                    'error-callback': () => this.set(''),
                });
            }).catch(() => {});
        },

        destroy() {
            if (this.widget !== null && window.turnstile) {
                window.turnstile.remove(this.widget);
            }
        },

        set(token) {
            this.$refs.token.value = token;
            this.$refs.token.dispatchEvent(new Event('input', { bubbles: true }));
        },

        reset() {
            this.set('');
            if (this.widget !== null && window.turnstile) {
                window.turnstile.reset(this.widget);
            }
        },
    }));
});
