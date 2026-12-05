<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Modules\Core\Support\Turnstile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser hardening on every web response: CSP with a per-request
 * nonce, clickjacking, MIME sniffing, referrer, powerful features, HSTS (https).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = config('xiahdeh.csp.enabled', true);

        // Strict mode: Livewire serves Alpine's CSP build (no eval). Decided here, before any view asks for the script tag.
        config(['livewire.csp_safe' => $csp && config('xiahdeh.csp.strict', false)]);

        // Livewire and Laravel read this nonce for the <script>/<style> tags they inject.
        $nonce = $csp ? Vite::useCspNonce() : null;

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $embed = $request->attributes->get(Embeddable::ATTRIBUTE); // null, or the features of an embeddable page
        if ($embed === null) {
            $headers->set('X-Frame-Options', 'DENY');
        }
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=(self), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // The Administration is never stored by a browser or a proxy.
        if ($request->is('administration', 'administration/*')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($csp && $nonce && ! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->policy($nonce, $embed));
        }

        return $response;
    }

    /** @param  ?list<string>  $embed  null for a page that may not be framed, else its features ("turnstile") */
    private function policy(string $nonce, ?array $embed): string
    {
        $extra = (array) config('xiahdeh.csp.extra', []);
        // Also on signed-in pages: the forms there load the widget after a wire:navigate, which keeps the policy of the first page loaded.
        if (in_array('turnstile', $embed ?? [], true) || Turnstile::enabled()) {
            $extra['script-src'][] = 'https://challenges.cloudflare.com';
            $extra['frame-src'][] = 'https://challenges.cloudflare.com';
        }
        $ancestors = $embed === null ? ["'none'"] : ["'self'", ...(array) config('xiahdeh.embed.ancestors', [])];
        $strict = (bool) config('xiahdeh.csp.strict', false);

        $directive = fn (string $name, array $base) => $name.' '.implode(' ', array_unique([
            ...$base,
            ...($extra[$name] ?? []),
        ]));

        return implode('; ', [
            "default-src 'self'",
            $directive('script-src', ["'self'", "'nonce-{$nonce}'", ...($strict ? [] : ["'unsafe-eval'"])]),
            $directive('style-src', ["'self'", "'nonce-{$nonce}'"]),
            "style-src-attr 'unsafe-inline'",
            $directive('img-src', ["'self'", 'data:', 'blob:']),
            $directive('font-src', ["'self'", 'data:']),
            $directive('connect-src', ["'self'"]),
            $directive('worker-src', ["'self'", 'blob:']),
            $directive('frame-src', ["'self'"]),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            'frame-ancestors '.implode(' ', $ancestors),
        ]);
    }
}
