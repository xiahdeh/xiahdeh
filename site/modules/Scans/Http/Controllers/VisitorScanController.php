<?php

namespace Modules\Scans\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Core\Support\Attempts;
use Modules\Core\Support\Turnstile;
use Modules\Scans\Domain\Actions\StartScan;
use Modules\Scans\Domain\Actions\StartVisitorScan;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ReportData;

/** The public form, framed on www.xiahdeh.com: an address, an e-mail and a consent in; the result page out. */
class VisitorScanController extends Controller
{
    /** A page of the marketing site can frame the form for one sub-pillar only (`?section=sobriety`): its report then shows that sub-pillar. */
    private static function section(mixed $value): ?string
    {
        return is_string($value) && in_array($value, ReportData::SUB_PILLARS, true) ? $value : null;
    }

    public function create(): View
    {
        return view('scans::visitor.form', ['siteKey' => Turnstile::siteKey(), 'section' => self::section(request()->query('section'))]);
    }

    public function store(Request $request, StartVisitorScan $startScan): RedirectResponse
    {
        // Each report is an e-mail sent to whatever address was typed: a runaway script must not use us to flood someone.
        Attempts::limit('visitor:ip:'.$request->ip(), 10, 600, 'address');

        $data = $request->validate([
            'address' => ['required', 'string', 'max:2048'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'consent' => ['accepted'],
            'section' => ['nullable', 'string', 'max:20'],
        ], [], ['address' => __('address'), 'email' => __('e-mail')]);

        $normalized = StartScan::normalize($data['address']);
        if (! StartScan::acceptable($normalized)) {
            throw ValidationException::withMessages(['address' => __('This address is not valid. Enter a site address such as https://example.com.')]);
        }

        // The anti-robot check comes first: a robot must not be able to use up someone else's e-mail quota.
        if (! Turnstile::verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => __('The anti-robot check failed. Reload the page and try again.')]);
        }
        Attempts::limit('visitor:mail:'.sha1(strtolower($data['email'])), 5, 3600, 'email');

        try {
            $token = $startScan($normalized, strtolower($data['email']), app()->getLocale());
        } catch (EngineException $e) {
            report($e);
            throw ValidationException::withMessages([$e->errorCode === 'invalid_email' ? 'email' : 'address' => $e->userMessage()]);
        }

        return redirect()->route('visitor.show', array_filter(['token' => $token, 'section' => self::section($data['section'] ?? null)]));
    }
}
