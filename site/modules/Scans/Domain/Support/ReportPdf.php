<?php

namespace Modules\Scans\Domain\Support;

use Illuminate\Support\Facades\Cache;
use Modules\Core\Support\Locales;
use Modules\Scans\Http\Livewire\ScanShow;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The PDF of the simple report. The site writes the report as one self-contained HTML document (styles, DM Sans and the
 * logo embedded) and the engine's browser prints it: the PDF is the same report as the page and the e-mail, in the
 * same words. Making one takes a few seconds of the engine's browser, so a finished PDF is kept for a few minutes.
 * When the engine is busy there is simply no PDF: the callers fall back to the link.
 */
final class ReportPdf
{
    private const KEEP_SECONDS = 600;

    public function __construct(private readonly Engine $engine) {}

    /**
     * @param  array<string, mixed>  $scan  the scan as the engine returns it (or its public view)
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $history  the analyses of the same address, oldest first, for the progress
     * @return ?string the PDF, or null when it cannot be made right now
     */
    public function make(array $scan, array $report, array $history, string $locale, string $cacheKey): ?string
    {
        $key = 'scan-pdf:'.$cacheKey.':'.$locale;
        $kept = Cache::get($key);
        if (is_string($kept)) {
            return base64_decode($kept, true) ?: null;
        }

        try {
            $pdf = $this->engine->pdf(self::html($scan, $report, $history, $locale));
        } catch (EngineException $e) {
            if ($e->errorCode !== 'busy') {
                report($e);
            }

            return null;
        } catch (Throwable $e) {
            // A report the page cannot print (an odd report from an older engine) must never stop the e-mail: it goes out without the PDF.
            report($e);

            return null;
        }
        Cache::put($key, base64_encode($pdf), self::KEEP_SECONDS);

        return $pdf;
    }

    /**
     * The download of the PDF, or null when it cannot be made right now.
     *
     * @param  array<string, mixed>  $scan
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $history
     */
    public function download(array $scan, array $report, array $history, string $cacheKey): ?StreamedResponse
    {
        $locale = Locales::supports((string) ($scan['locale'] ?? '')) ? (string) $scan['locale'] : app()->getLocale();
        $pdf = $this->make($scan, $report, $history, $locale, $cacheKey);
        if ($pdf === null) {
            return null;
        }
        $name = 'analyse-'.(preg_replace('/[^a-z0-9.-]+/', '-', strtolower((string) ($scan['host'] ?? 'site'))) ?: 'site').'.pdf';

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, $name, ['Content-Type' => 'application/pdf']);
    }

    /**
     * @param  array<string, mixed>  $scan
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $history
     */
    public static function html(array $scan, array $report, array $history, string $locale): string
    {
        $before = app()->getLocale();
        app()->setLocale($locale);
        try {
            $tools = array_values(array_filter(array_map(fn (string $tool) => ReportData::tool($report, $tool, null, $locale), ReportData::TOOL_ORDER)));

            return view('scans::pdf.report', [
                'scan' => $scan,
                'report' => $report,
                'history' => $history,
                'tags' => ScanTags::for($scan, false, null, is_string($report['engineVersion'] ?? null) ? $report['engineVersion'] : null),
                'tools' => $tools,
                'limit' => ScanShow::SIMPLE_LIMIT,
                'bookingUrl' => ReportSettings::bookingUrl(),
                'css' => self::css(),
                'logo' => self::dataUri(dirname(__DIR__, 3).'/Core/resources/assets/img/xiahdeh-logo.png', 'image/png'),
                'mark' => self::dataUri(dirname(__DIR__, 3).'/Core/resources/assets/img/xiahdeh-mark.png', 'image/png'),
            ])->render();
        } finally {
            app()->setLocale($before);
        }
    }

    /** The brand tokens, the font and the PDF's own rules, in one string. */
    private static function css(): string
    {
        $core = dirname(__DIR__, 3).'/Core/resources/assets';

        return '@font-face{font-family:"DM Sans";src:url("'.self::dataUri($core.'/fonts/dm-sans.woff2', 'font/woff2').'") format("woff2");font-weight:100 900;font-style:normal;}'
            .(string) file_get_contents($core.'/css/01-tokens.css')
            .(string) file_get_contents(dirname(__DIR__, 2).'/resources/pdf/report.css');
    }

    private static function dataUri(string $file, string $mime): string
    {
        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file));
    }
}
