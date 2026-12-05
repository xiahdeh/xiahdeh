<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The whole application is private (the marketing site lives on www): no response of any kind is to be indexed.
 * Global middleware, so pages, the API, error pages and the script routes are all covered. A response that already
 * states its own policy (a shared client link) keeps it. public/robots.txt, .htaccess and the Caddyfile cover the rest.
 */
class NoIndex
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
