<?php

/*
| Application-level settings shared by every module. Secrets and per-environment
| values come from .env only; nothing here is a secret.
*/

return [

    'name' => 'XIAHDEH',

    // Public marketing site (www). Used for "Back to site", legal links, e-mails.
    'site_url' => env('XIAHDEH_SITE_URL', 'https://www.xiahdeh.com'),

    // Where the invitation at the end of a report leads (an administrator can set another page in the settings).
    'booking_url' => env('XIAHDEH_BOOKING_URL', 'https://meet.brevo.com/xiahdeh'),

    // Sign-in code by e-mail: always asked of administrators (set to false only on a development machine without mail).
    'two_factor' => ['administrators' => (bool) env('XIAHDEH_2FA_ADMINS', true)],

    // Interface languages (code => name in its own language). English is the source of every text, so it needs no
    // file; adding a language = one resources/lang/<code>.json per module (docs/LANGUAGES.md). The default language
    // is APP_LOCALE. XIAHDEH_LOCALE_DETECT=true also follows the visitor's browser language when nothing was chosen.
    'locales' => ['fr' => 'Français', 'en' => 'English'],
    'detect_locale' => env('XIAHDEH_LOCALE_DETECT', false),

    // Reverse proxies whose X-Forwarded-* headers are trusted: * (all), or a comma separated list of IPs/CIDRs.
    // Empty by default: set it only when the app really is behind a proxy (VPS with Caddy).
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'support_email' => env('XIAHDEH_SUPPORT_EMAIL', 'contact@xiahdeh.com'),

    // The closing line of every e-mail written to a person (its source text is translated).
    'mail' => ['signature' => env('XIAHDEH_MAIL_SIGNATURE', 'The XIAHDEH team')],

    // Notification clean-up (days): the read ones first, then any.
    'notifications' => [
        'keep_read_days' => (int) env('XIAHDEH_NOTIFICATIONS_KEEP_READ_DAYS', 30),
        'keep_days' => (int) env('XIAHDEH_NOTIFICATIONS_KEEP_DAYS', 90),
    ],

    // Where new releases come from (Administration > System): the GitHub Releases of owner/name, read with a READ-ONLY token.
    // A release installs only when signed by the owner's private key (config/release-public-key.pem holds the public one).
    'update' => [
        'repo' => env('XIAHDEH_UPDATE_REPO'),
        'token' => env('XIAHDEH_UPDATE_TOKEN'),
        // Largest release package accepted (MB), whichever way it arrives.
        'max_mb' => (int) env('XIAHDEH_UPDATE_MAX_MB', 150),
        // The engine is updated by the HOST (server/engine-update.sh). In Docker this folder is mounted (/updates): the site drops
        // a request file in its trigger/ subfolder after installing a release and reads status.json. Empty in development.
        'engine_dir' => env('XIAHDEH_ENGINE_UPDATES_DIR'),
    ],

    // The scan engine (api/, the Node API). Inside Docker it is reached by its service name; the key belongs to
    // an engine "client" created with `node bin/clients.js create` and never reaches the browser.
    'engine' => [
        'url' => env('ENGINE_URL', 'http://engine:3001'),
        'key' => env('ENGINE_API_KEY'),
        'timeout' => (int) env('ENGINE_TIMEOUT', 10),
        // A second engine client, with the "public" role, for scans started by visitors (e-mail and consent required).
        'public_key' => env('ENGINE_PUBLIC_KEY'),
        // Secrets of the webhooks (scan finished / failed) of those two clients: each signs the calls the engine makes to
        // /webhooks/engine for its own scans (visitors' scans: ENGINE_WEBHOOK_SECRET; the scans of the site's users and schedules: ENGINE_WEBHOOK_SECRET_SITE).
        'webhook_secrets' => array_values(array_filter([env('ENGINE_WEBHOOK_SECRET'), env('ENGINE_WEBHOOK_SECRET_SITE')])),
    ],

    // Sites whose pages may frame the visitor pages (/scanner, /rapport/...): the marketing site.
    'embed' => [
        'ancestors' => array_values(array_filter(preg_split('/[\s,]+/', (string) env('XIAHDEH_EMBED_ANCESTORS', 'https://www.xiahdeh.com https://xiahdeh.com')) ?: [])),
    ],

    // Cloudflare Turnstile, the anti-robot check of the public form. Without both keys the form refuses every scan.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    /*
    | Content-Security-Policy. `strict` (default) removes 'unsafe-eval': the app then runs Livewire's CSP build
    | of Alpine, so views may only use method/property expressions and Alpine.data() components (data attributes
    | carry the values). `extra` adds origins per directive,
    | e.g. ['frame-src' => ['https://challenges.cloudflare.com']].
    */
    'csp' => [
        'enabled' => env('XIAHDEH_CSP', true),
        'strict' => env('XIAHDEH_CSP_STRICT', true),
        'extra' => [
            'connect-src' => [],
            'img-src' => [],
            'script-src' => [],
            'style-src' => [],
            'font-src' => [],
            'frame-src' => [],
            'worker-src' => [],
        ],
    ],

    // Disk for private files. "local" on a single server.
    'files_disk' => env('XIAHDEH_FILES_DISK', 'local'),

];
