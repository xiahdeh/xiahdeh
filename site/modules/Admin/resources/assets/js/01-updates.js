// Administration > System: "Install now" / "Continue now". Once an update is asked (the "update-advance" event of the page) or
// when the button marked data-update-continue is pressed, the page calls the advance address once per step (unpack and write
// the files, then migrations and checks) until the update is over, then reloads. Plain listeners on the document, not an
// Alpine component: they work whether the page was loaded whole or reached by wire:navigate, and the script runs once.
// The address and the words come from data-* attributes of the block marked data-update-url (no inline code in the markup).
(() => {
    if (window.xiahdehUpdateRunner) { return; }
    window.xiahdehUpdateRunner = true;

    const over = ['idle', 'done', 'failed', 'rolled_back'];
    let running = false;

    const say = (message, type) => window.dispatchEvent(new CustomEvent('toast', { detail: { message, type } }));
    const block = () => document.querySelector('[data-update-url]');

    async function run() {
        const target = block();
        if (running || !target) { return; }
        running = true;
        const url = target.dataset.updateUrl;
        const token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        say(target.dataset.working, 'success');

        for (let attempt = 0; attempt < 60; attempt++) {
            let data = null;
            try {
                const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
                if (!response.ok && attempt === 0) {
                    say(target.dataset.failed + ' (HTTP ' + response.status + ')', 'error');
                    running = false;
                    return;
                }
                data = response.ok ? await response.json() : null;
            } catch (error) {
                data = null; // the answer of a step that replaced the files can be cut: the next call tells where things stand
            }
            if (data && over.includes(data.status)) { break; }
            await new Promise((resolve) => setTimeout(resolve, 1500));
        }

        running = false;
        window.location.reload();
    }

    window.addEventListener('update-advance', run);
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-update-continue]')) { run(); }
    });
})();
