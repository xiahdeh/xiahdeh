<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Modules\Core\Events\LocaleChanged;
use Modules\Core\Support\Locales;
use Symfony\Component\HttpFoundation\Response;

/**
 * The interface language. In order: `?lang=xx` (a click on the language switcher, remembered), the session
 * (filled at sign-in from the member's saved choice), the cookie of a visitor, the browser's language when
 * XIAHDEH_LOCALE_DETECT is on, otherwise the application's default locale.
 */
class SetLocale
{
    public const COOKIE = 'xiahdeh_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $requested = $request->query('lang');
        if ($request->isMethod('GET') && is_string($requested) && Locales::supports($requested)) {
            $request->session()->put('locale', $requested);
            Cookie::queue(self::COOKIE, $requested, 60 * 24 * 365);
            if ($request->user()) {
                LocaleChanged::dispatch($request->user(), $requested);
            }

            return redirect()->to($request->fullUrlWithoutQuery('lang'));
        }

        $locale = $request->session()->get('locale');
        if (! is_string($locale) || ! Locales::supports($locale)) {
            $locale = $request->cookie(self::COOKIE);
        }
        if ((! is_string($locale) || ! Locales::supports($locale)) && config('xiahdeh.detect_locale')) {
            $locale = $request->getPreferredLanguage(array_keys(Locales::available()));
        }
        if (is_string($locale) && Locales::supports($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
