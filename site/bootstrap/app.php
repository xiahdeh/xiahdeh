<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Read by the server to draw the side menu in its remembered state; holds no secret.
        $middleware->encryptCookies(except: ['xiahdeh_sidenav']);
        // Only the host of APP_URL is answered (forged Host headers cannot poison links, redirects or e-mails).
        // Laravel skips this check in local development and in the tests.
        $middleware->trustHosts(subdomains: false);
        // Stays reachable while the site is in maintenance (an update puts it there between its two steps): "Install now"
        // (Administration > System, an administrator signed in anyway), and the sign-in page and Livewire so that an
        // administrator can sign in (the sign-in then gives them the pass, ordinary members are refused).
        $middleware->preventRequestsDuringMaintenance(except: ['administration/systeme/avancer', 'connexion', 'livewire*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
