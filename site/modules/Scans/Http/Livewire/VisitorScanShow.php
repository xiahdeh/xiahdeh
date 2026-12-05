<?php

namespace Modules\Scans\Http\Livewire;

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Core\Support\Locales;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ReportData;
use Modules\Scans\Domain\Support\ReportPdf;
use Modules\Scans\Domain\Support\ScanTags;
use Modules\Scans\Http\Livewire\Concerns\OpensRules;

/**
 * The simple report of a scan, reached from the form, from the e-mail or from a link sent to a prospect: the link is the
 * scan's secret token, so only the scores and the written analysis are shown, never the technical detail. Polls only
 * while the scan runs; the person waiting can stop it.
 */
#[Layout('core::layouts.embed')]
class VisitorScanShow extends Component
{
    use OpensRules;

    #[Locked]
    public string $token = '';

    /** One sub-pillar only (an iframe made for a page about that subject): its grade and the tools that judge it. */
    #[Url(as: 'section', except: '')]
    public string $section = '';

    public function mount(string $token, Engine $engine): void
    {
        $this->token = $token;
        // Unknown token => 404 right away.
        abort_if($this->fetch($engine)['scan'] === null, 404);
    }

    public function downloadPdf(ReportPdf $pdf, Engine $engine)
    {
        // Printing a PDF costs the engine a few seconds of browser: a visitor may ask for a handful of them, not hundreds.
        $limitKey = 'scan-pdf:'.request()->ip();
        if (RateLimiter::tooManyAttempts($limitKey, 6)) {
            $this->dispatch('toast', message: __('Too many attempts. Try again in a few minutes.'), type: 'warning');

            return null;
        }
        RateLimiter::hit($limitKey, 600);

        $data = $this->fetch($engine);
        abort_if($data['scan'] === null, 404);
        if ($data['unavailable'] || ($data['scan']['status'] ?? null) !== 'done') {
            $this->dispatch('toast', message: __('The scan engine is not available right now. Try again in a moment.'), type: 'error');

            return null;
        }

        $download = $pdf->download($data['scan'], $data['report'] ?? [], $data['history'], $this->token);
        if ($download === null) {
            $this->dispatch('toast', message: __('The PDF cannot be made right now. Try again in a minute.'), type: 'warning');
        }

        return $download;
    }

    public function cancel(Engine $engine): void
    {
        try {
            $stopped = $engine->cancelByToken($this->token);
        } catch (EngineException $e) {
            report($e);
            $this->dispatch('toast', message: __('The scan engine is not available right now. Try again in a moment.'), type: 'error');

            return;
        }
        $this->dispatch('toast', message: $stopped ? __('The analysis was stopped.') : __('This analysis is already over.'), type: $stopped ? 'success' : 'warning');
    }

    /**
     * @return array{scan: ?array<string, mixed>, position: int, report: ?array<string, mixed>, history: list<array<string, mixed>>, unavailable: bool} scan = null when it does not exist,
     *                                                                                                                                                  an empty array when the engine could not be reached
     */
    private function fetch(Engine $engine): array
    {
        try {
            $data = $engine->publicScan($this->token);

            return ['scan' => $data['scan'] ?? null, 'position' => (int) ($data['position'] ?? 0), 'report' => $data['report'] ?? null, 'history' => $data['history'] ?? [], 'unavailable' => false];
        } catch (EngineException $e) {
            report($e);

            return ['scan' => [], 'position' => 0, 'report' => null, 'history' => [], 'unavailable' => true];
        }
    }

    public function render(Engine $engine)
    {
        $data = $this->fetch($engine);
        abort_if($data['scan'] === null, 404);
        $scan = $data['scan'];

        // The page speaks the language the scan was asked in (the e-mail link opens without any language choice).
        if (isset($scan['locale']) && Locales::supports($scan['locale'])) {
            app()->setLocale($scan['locale']);
        }

        $report = $data['report'] ?? [];
        $section = in_array($this->section, ReportData::SUB_PILLARS, true) ? $this->section : null;
        $toolNames = $section === null ? ReportData::TOOL_ORDER : ReportData::toolsOf($section);
        $tools = $report === [] ? [] : array_values(array_filter(array_map(fn (string $t) => ReportData::tool($report, $t, $section, app()->getLocale()), $toolNames)));
        // Only the rules the page lists can be opened, whatever the address says.
        $shownKeys = collect($tools)->flatMap(fn (array $t) => array_column(array_slice(array_values(array_filter($t['rules'], fn (array $r) => $r['status'] !== 'passed')), 0, ScanShow::SIMPLE_LIMIT), 'key'))->all();

        return view('scans::livewire.visitor-scan-show', [
            'scan' => $scan,
            'position' => $data['position'],
            'report' => $report,
            'tools' => $tools,
            'focus' => $section,
            'detail' => $report === [] ? null : $this->openedRule($report, $shownKeys, app()->getLocale()),
            'history' => $data['history'],
            'tags' => ScanTags::for($scan, false, null, is_string($report['engineVersion'] ?? null) ? $report['engineVersion'] : null),
            'unavailable' => $data['unavailable'],
            'running' => in_array($scan['status'] ?? null, ['queued', 'running'], true),
        ])->title($scan['host'] ?? __('Scan'));
    }
}
