/*
 * Page skeleton on navigation (wire:navigate), drawn from the real page, fully automatic.
 *
 * 1. Every page that is shown leaves a light "wireframe" of itself in localStorage (where its titles, texts,
 *    images, buttons and cards sit; numbers only, no text).
 * 2. When the browser is idle, the pages the member is likely to open next (menu, tab bar, account menu, one card
 *    link) that have no wireframe yet are fetched in the background and measured off screen ("probe"), so even a
 *    first visit gets a skeleton that looks like the page. Nothing is shown and no script of the probed page runs.
 * 3. When a link is clicked, the skeleton is painted from that wireframe the instant the click is released.
 *    Without a wireframe (or without storage) the generic skeleton rendered by the layout is shown.
 *
 * The skeleton is an overlay over #content, the old page stays under it. Only CSSOM styles are set from here
 * (allowed by the strict CSP). A new module, shortcode or block needs nothing: it is read from the rendered page.
 */
(() => {
    const root = document.documentElement;
    const PREFIX = 'xiahdeh:wireframe:v1:';
    const PROBED = 'xiahdeh:wireframe:probed';
    const MAX_SHAPES = 220;
    const MAX_DEPTH = 2200;
    const MAX_PROBES = 8;
    const PAGE_BG = 'rgb(254, 246, 235)';
    const SKIP_TAGS = new Set(['script', 'style', 'template', 'option', 'br', 'source', 'track', 'noscript']);
    const MEDIA_TAGS = new Set(['img', 'picture', 'video', 'canvas']);
    const CONTROL_TAGS = new Set(['input', 'select', 'textarea', 'button']);
    const SVG_NS = 'http://www.w3.org/2000/svg';
    let safety = null;
    let captureTimer = null;
    let probing = false;
    let genericHtml = null;

    const storageGet = (key) => { try { return JSON.parse(localStorage.getItem(key)); } catch (e) { return null; } };
    const storageSet = (key, value) => { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage unavailable or full */ } };
    const probedGet = () => { try { return new Set(JSON.parse(sessionStorage.getItem(PROBED)) || []); } catch (e) { return new Set(); } };
    const probedAdd = (key) => { try { const set = probedGet(); set.add(key); sessionStorage.setItem(PROBED, JSON.stringify([...set])); } catch (e) { /* ignore */ } };

    // One wireframe per page layout: screen size class and the path with ids/tokens folded to "*".
    const keyOf = (url) => {
        const size = window.innerWidth < 768 ? 'm' : (window.innerWidth < 992 ? 't' : 'd');
        const path = new URL(url, location.origin).pathname
            .split('/').map((part) => (/^\d+$/.test(part) || part.length > 24 ? '*' : part)).join('/');
        return PREFIX + size + ':' + path;
    };

    const visible = (el, style) => {
        // Opacity is not tested: the page-in animation starts at 0 and would hide the whole page from the capture.
        if (typeof el.checkVisibility === 'function') { return el.checkVisibility({ checkVisibilityCSS: true }); }
        return style.visibility !== 'hidden' && style.display !== 'none' && (el.offsetParent !== null || style.position === 'fixed');
    };

    const radiusOf = (style, rect) => {
        const raw = style.borderTopLeftRadius;
        const value = parseFloat(raw) || 0;
        return Math.round(raw.includes('%') ? Math.min(rect.width, rect.height) * value / 100 : Math.min(value, 48));
    };

    const hasOwnText = (el) => Array.prototype.some.call(el.childNodes, (n) => n.nodeType === 3 && n.textContent.trim() !== '');

    const isPanel = (style, rect, width) => {
        const bg = style.backgroundColor;
        const filled = bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent' && bg !== PAGE_BG;
        const edged = parseFloat(style.borderTopWidth) > 0 && style.borderTopStyle !== 'none';
        const raised = style.boxShadow !== 'none';
        return (filled || edged || raised) && rect.width >= 120 && rect.height >= 48
            && (parseFloat(style.borderTopLeftRadius) > 0 || rect.width < width * 0.98);
    };

    // Reads the layout of the laid-out element `main` (the live #content, or a probe copy): [type, x, y, width,
    // height, radius] per shape, x and width as fractions of its width, y and height in pixels. Null if too poor.
    const shapesOf = (main) => {
        const box = main.getBoundingClientRect();
        if (box.width < 200) { return null; }
        const unit = (px) => Math.round(px / box.width * 1000) / 1000;
        const shapes = [];
        const taken = new Set();

        for (const el of main.querySelectorAll('*')) {
            if (shapes.length >= MAX_SHAPES) { break; }
            const tag = el.tagName.toLowerCase();
            if (SKIP_TAGS.has(tag) || (el.namespaceURI === SVG_NS && tag !== 'svg') || el.closest('.nav-skeleton, [hidden], dialog, .toasts')) { continue; }
            let covered = false;
            for (let p = el.parentElement; p && p !== main; p = p.parentElement) { if (taken.has(p)) { covered = true; break; } }
            if (covered) { continue; }

            const rect = el.getBoundingClientRect();
            const top = rect.top - box.top;
            if (rect.width < 8 || rect.height < 8 || top > MAX_DEPTH || top + rect.height < 0) { continue; }
            const style = getComputedStyle(el);
            if (!visible(el, style)) { continue; }

            if (MEDIA_TAGS.has(tag) || (tag === 'svg' && rect.width >= 40 && rect.height >= 40) || (style.backgroundImage.startsWith('url(') && rect.width > 40 && rect.height > 40)) {
                taken.add(el);
                shapes.push(['media', unit(rect.left - box.left), Math.round(top), unit(rect.width), Math.round(rect.height), radiusOf(style, rect)]);
            } else if (tag === 'svg') {
                continue;
            } else if (CONTROL_TAGS.has(tag) || el.matches('.btn, .icon-btn, .pill, .chip, .avatar, .toggle')) {
                taken.add(el);
                shapes.push(['control', unit(rect.left - box.left), Math.round(top), unit(rect.width), Math.round(rect.height), radiusOf(style, rect)]);
            } else if (hasOwnText(el) && style.display !== 'inline') {
                taken.add(el);
                const range = document.createRange();
                range.selectNodeContents(el);
                const text = range.getBoundingClientRect();
                const size = parseFloat(style.fontSize) || 14;
                const line = parseFloat(style.lineHeight) || size * 1.3;
                const lines = Math.max(1, Math.min(8, Math.round(text.height / line)));
                const bar = Math.round(Math.min(size * 0.95, line * 0.8));
                for (let i = 0; i < lines; i++) {
                    const w = i === lines - 1 && lines > 1 ? text.width * 0.6 : text.width;
                    shapes.push(['text', unit(text.left - box.left), Math.round(text.top - box.top + i * line + (line - bar) / 2), unit(w), bar, 4]);
                }
            } else if (isPanel(style, rect, box.width)) {
                shapes.push(['panel', unit(rect.left - box.left), Math.round(top), unit(rect.width), Math.round(rect.height), radiusOf(style, rect)]);
            }
        }

        return shapes.length >= 3 ? shapes : null;
    };

    // The page that is on screen.
    const capture = () => {
        const main = document.getElementById('content');
        if (!main || root.hasAttribute('data-navigating')) { return; }
        const shapes = shapesOf(main);
        if (shapes) { storageSet(keyOf(location.href), { s: shapes }); }
    };

    // Turns the #content of a fetched page into an inert copy that can be measured: nothing that only shows
    // after a script ran (x-show, wire:loading…) is kept, and every x-*, wire:* and @/: attribute is removed so
    // neither Alpine nor Livewire ever sees it. Scripts parsed by DOMParser never run.
    const inertCopy = (html) => {
        const content = new DOMParser().parseFromString(html, 'text/html').getElementById('content');
        if (!content) { return null; }
        content.querySelectorAll('script, template, noscript, .nav-skeleton').forEach((el) => el.remove());
        const attributes = (el) => Array.from(el.attributes).map((a) => a.name);
        for (const el of Array.from(content.querySelectorAll('*'))) {
            // wire:loading.class / .attr / .remove only change classes or attributes, the element itself is shown.
            if (attributes(el).some((n) => /^(x-show|x-cloak|x-if)/.test(n) || (/^wire:(loading|offline|dirty)/.test(n) && !/\.(class|attr|remove)/.test(n)))) { el.remove(); }
        }
        for (const el of [content, ...content.querySelectorAll('*')]) {
            for (const name of attributes(el)) {
                if (/^(x-|wire:|@|:)/.test(name)) { el.removeAttribute(name); }
            }
        }
        content.removeAttribute('id');
        return content;
    };

    // Fetches a page and measures it off screen. Resolves when done, never rejects.
    const probe = async (url) => {
        let host = null;
        try {
            const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
            if (!response.ok || !(response.headers.get('content-type') || '').includes('text/html')) { return; }
            const key = keyOf(response.url);
            if (storageGet(key)) { return; }
            const content = inertCopy(await response.text());
            if (!content) { return; }
            host = document.createElement('div');
            host.inert = true;
            host.setAttribute('aria-hidden', 'true');
            host.style.position = 'fixed';
            host.style.left = '-99999px';
            host.style.top = '0';
            host.style.width = root.clientWidth + 'px';
            host.style.pointerEvents = 'none';
            host.appendChild(document.adoptNode(content));
            document.body.appendChild(host);
            await new Promise((resolve) => setTimeout(resolve, 700));
            const shapes = shapesOf(content);
            if (shapes) { storageSet(key, { s: shapes }); }
        } catch (e) { /* offline, redirected away, anything: the generic skeleton stays */
        } finally {
            if (host) { host.remove(); }
        }
    };

    // Probes, one at a time while the browser is idle, the pages reachable from this one that have no wireframe.
    const probeNext = async () => {
        if (probing || document.hidden || root.hasAttribute('data-navigating') || (navigator.connection && navigator.connection.saveData)) { return; }
        probing = true;
        try {
            const done = probedGet();
            const current = keyOf(location.href);
            const wanted = new Map();
            const selector = '.mainnav a[href], .tabbar a[href], .dropdown__item[href], #content a[wire\\:navigate\\.hover][href], #content a[wire\\:navigate][href]';
            for (const link of document.querySelectorAll(selector)) {
                const url = new URL(link.getAttribute('href'), location.href);
                if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search)) { continue; }
                const key = keyOf(url);
                if (key !== current && !wanted.has(key) && !done.has(key) && !storageGet(key)) { wanted.set(key, url.href); }
                if (wanted.size >= MAX_PROBES) { break; }
            }
            for (const [key, href] of wanted) {
                if (document.hidden || root.hasAttribute('data-navigating')) { break; }
                probedAdd(key);
                await probe(href);
                await new Promise((resolve) => setTimeout(resolve, 600));
            }
        } finally {
            probing = false;
        }
    };

    const idle = (callback, delay) => setTimeout(() => (window.requestIdleCallback ? requestIdleCallback(callback, { timeout: 2000 }) : callback()), delay);

    const scheduleCapture = () => {
        clearTimeout(captureTimer);
        // Wait for the page-in animation, fonts and the first Livewire refresh to settle, then look at the neighbours.
        captureTimer = setTimeout(() => {
            capture();
            idle(probeNext, 1500);
        }, 900);
    };

    const paint = (overlay, url) => {
        if (genericHtml === null) { genericHtml = overlay.innerHTML; }
        const data = storageGet(keyOf(url));
        if (!data || !Array.isArray(data.s) || data.s.length < 3) {
            if (overlay.classList.contains('nav-skeleton--wire')) {
                overlay.classList.remove('nav-skeleton--wire');
                overlay.style.height = '';
                overlay.innerHTML = genericHtml;
            }
            return;
        }
        const fragment = document.createDocumentFragment();
        let bottom = 0;
        for (const [type, x, y, w, h, radius] of data.s) {
            const shape = document.createElement('div');
            shape.className = 'nav-skeleton__shape nav-skeleton__shape--' + type;
            shape.style.left = (x * 100) + '%';
            shape.style.top = y + 'px';
            shape.style.width = (w * 100) + '%';
            shape.style.height = h + 'px';
            shape.style.borderRadius = radius + 'px';
            bottom = Math.max(bottom, y + h);
            fragment.appendChild(shape);
        }
        overlay.replaceChildren(fragment);
        overlay.classList.add('nav-skeleton--wire');
        overlay.style.height = 'max(100%, ' + (bottom + 48) + 'px)';
    };

    // Screen readers: "Loading…" while the next page loads, then its title, and the focus moves to the new page
    // (a page that is swapped in place gives no signal on its own). The first view of a visit is not announced.
    let firstView = true;
    const announce = (text) => {
        const live = document.getElementById('announcer');
        if (!live) { return; }
        live.textContent = '';
        setTimeout(() => { live.textContent = text; }, 60);
    };
    const busy = (on) => {
        const main = document.getElementById('content');
        if (main) { if (on) { main.setAttribute('aria-busy', 'true'); } else { main.removeAttribute('aria-busy'); } }
    };

    const stop = () => { clearTimeout(safety); root.removeAttribute('data-navigating'); busy(false); };

    // The flag goes up as soon as a wire:navigate link is released and comes down when the new page is in place
    // (back/forward pages come from the cache, they are instant: no skeleton). The timer is a safety net.
    document.addEventListener('livewire:navigate', (event) => {
        if (event.defaultPrevented || event.detail.cached || event.detail.history) { return; }
        const overlay = document.querySelector('#content > .nav-skeleton');
        if (overlay) { paint(overlay, event.detail.url); }
        root.setAttribute('data-navigating', '');
        busy(true);
        const live = document.getElementById('announcer');
        if (live && live.dataset.loading) { announce(live.dataset.loading); }
        clearTimeout(safety);
        safety = setTimeout(stop, 15000);
    });
    document.addEventListener('livewire:navigated', () => {
        stop();
        scheduleCapture();
        if (firstView) { firstView = false; return; }
        announce(document.title);
        const main = document.getElementById('content');
        if (main) { main.focus({ preventScroll: true }); }
    });
    window.addEventListener('pageshow', stop);
    window.addEventListener('load', scheduleCapture);
})();
