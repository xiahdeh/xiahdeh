<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a page sit in an iframe on the allowed sites (`xiahdeh.embed.ancestors`, the marketing site by default); every
 * other page stays unframeable. `embeddable:turnstile` also lets the page load Cloudflare's Turnstile widget.
 * The decision is made by {@see SecurityHeaders}, which reads the request attributes once the response exists.
 */
class Embeddable
{
    public const ATTRIBUTE = 'xiahdeh.embed';

    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        $request->attributes->set(self::ATTRIBUTE, $features);

        return $next($request);
    }
}
