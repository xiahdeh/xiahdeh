<?php

namespace Modules\Scans\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Accounts\Domain\Models\User;
use Modules\Scans\Domain\Actions\ManageScans;
use Modules\Scans\Domain\Support\ChartWindow;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ReportData;
use Modules\Scans\Domain\Support\ReportPdf;
use Modules\Scans\Domain\Support\ScanAccess;
use Modules\Scans\Domain\Support\ScanTags;
use Modules\Scans\Http\Livewire\Concerns\OpensRules;

/**
 * One scan: live progress while it runs (and a way to stop it), then its report. Everybody sees the simple report (the one
 * sent to prospects); administrators can switch to the full report: sub-pillar by sub-pillar, tool by tool, every rule
 * with its explanation in a side panel. The page polls only while the scan is not finished.
 */
#[Layout('core::layouts.app')]
class ScanShow extends Component
{
    use OpensRules;

    /** How many rules of each tool the simple report lists. */
    public const SIMPLE_LIMIT = 5;

    public const FILTERS = ['failed', 'passed', 'all'];

    #[Locked]
    public string $id = '';

    #[Url(as: 'vue', except: 'simple')]
    public string $view = 'simple';

    #[Url(as: 'section', except: '')]
    public string $section = '';

    #[Url(as: 'outil', except: '')]
    public string $tool = '';

    #[Url(as: 'appareil', except: 'mobile')]
    public string $device = 'mobile';

    #[Url(as: 'filtre', except: 'failed')]
    public string $filter = 'failed';

    /** The period of the progress chart (see ChartWindow), how many periods back, and the two dates of a custom period. */
    #[Url(as: 'periode', except: ChartWindow::DEFAULT)]
    public string $range = ChartWindow::DEFAULT;

    #[Url(as: 'decalage', except: 0)]
    public int $shift = 0;

    #[Url(as: 'du', except: '')]
    public string $from = '';

    #[Url(as: 'au', except: '')]
    public string $to = '';

    public function mount(string $id, Engine $engine): void
    {
        $this->id = $id;
        // Unknown scan (or somebody else's) => 404 right away.
        abort_if($this->fetch($engine)['scan'] === null, 404);
        $this->normalize();
    }

    /** Whatever the address says, a value outside the known ones falls back to the default; the full report is for administrators. */
    private function normalize(): void
    {
        $this->view = $this->view === 'complete' && ScanAccess::isAdministrator() ? 'complete' : 'simple';
        $this->section = in_array($this->section, ReportData::SUB_PILLARS, true) ? $this->section : '';
        $this->tool = in_array($this->tool, ReportData::TOOL_ORDER, true) ? $this->tool : '';
        $this->device = $this->device === 'desktop' ? 'desktop' : 'mobile';
        $this->filter = in_array($this->filter, self::FILTERS, true) ? $this->filter : 'failed';
        $this->range = ChartWindow::range($this->range);
        $this->shift = max(0, min($this->shift, 520));
        if ($this->range === ChartWindow::CUSTOM && $this->from === '' && $this->to === '') {
            [$this->from, $this->to] = ChartWindow::defaultDates();
        }
    }

    public function updatedRange(): void
    {
        $this->shift = 0;
        $this->normalize();
    }

    /** The arrows of the chart: 1 = one period further into the past, -1 = one period back toward today. */
    public function shiftChart(int $direction): void
    {
        if ($this->range === ChartWindow::CUSTOM) {
            [$this->from, $this->to] = ChartWindow::shiftDates($this->from, $this->to, $direction);
        } else {
            $this->shift += $direction <=> 0;
        }
        $this->normalize();
    }

    public function setView(string $view): void
    {
        $this->view = $view;
        $this->rule = '';
        $this->normalize();
    }

    public function setSection(string $section): void
    {
        $this->section = $section;
        $this->tool = '';
        $this->rule = '';
        $this->normalize();
    }

    public function setTool(string $tool): void
    {
        $this->tool = $tool;
        $this->rule = '';
        $this->normalize();
    }

    public function setDevice(string $device): void
    {
        $this->device = $device;
        $this->rule = '';
        $this->normalize();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->normalize();
    }

    public function downloadPdf(ReportPdf $pdf, Engine $engine)
    {
        $data = $this->fetch($engine);
        abort_if($data['scan'] === null, 404);
        if ($data['unavailable'] || ($data['scan']['status'] ?? null) !== 'done') {
            $this->dispatch('toast', message: __('The scan engine is not available right now. Try again in a moment.'), type: 'error');

            return null;
        }

        $download = $pdf->download($data['scan'], $data['report'] ?? [], $data['history'], $this->id);
        if ($download === null) {
            $this->dispatch('toast', message: __('The PDF cannot be made right now. Try again in a minute.'), type: 'warning');
        }

        return $download;
    }

    /** The name of the account that owns the analysis (null for a visitor or a partner calling the API). */
    private function ownerName(array $scan): ?string
    {
        $owner = $scan['owner'] ?? null;

        return is_string($owner) && ctype_digit($owner) ? User::query()->find((int) $owner)?->name : null;
    }

    public function cancel(ManageScans $scans): void
    {
        try {
            $stopped = $scans->cancel($this->id);
        } catch (EngineException $e) {
            report($e);
            $this->dispatch('toast', message: __('The scan engine is not available right now. Try again in a moment.'), type: 'error');

            return;
        }
        $this->dispatch('toast', message: $stopped ? __('The analysis was stopped.') : __('This analysis is already over.'), type: $stopped ? 'success' : 'warning');
    }

    public function pin(ManageScans $scans, bool $pinned): void
    {
        $this->run(fn () => $scans->pin($this->id, $pinned), $pinned ? __('Analysis added to favourites.') : __('Analysis removed from favourites.'));
    }

    /** Deletes this analysis for good (the engine stops it first if it is still running), then goes back: to a new analysis if it was running, else to the list. */
    public function delete(ManageScans $scans, Engine $engine)
    {
        $status = $this->fetch($engine)['scan']['status'] ?? null;
        if (! $this->run(fn () => $scans->delete($this->id), __('Analysis deleted.'))) {
            return null;
        }

        return $this->redirectRoute(in_array($status, ['queued', 'running'], true) ? 'scans.create' : 'scans.index', navigate: true);
    }

    /** Runs a change on this analysis and says how it went; true when it was done. */
    private function run(callable $action, string $success): bool
    {
        try {
            $done = $action();
        } catch (EngineException $e) {
            report($e);
            $this->dispatch('toast', message: __('The scan engine is not available right now. Try again in a moment.'), type: 'error');

            return false;
        }
        $this->dispatch('toast', message: $done ? $success : __('This analysis no longer exists.'), type: $done ? 'success' : 'warning');

        return $done;
    }

    /**
     * @return array{scan: ?array<string, mixed>, report: ?array<string, mixed>, history: list<array<string, mixed>>, unavailable: bool} scan = null when it does
     *                                                                                                                                   not exist or is not this user's, an empty array when the engine could not be reached
     */
    private function fetch(Engine $engine): array
    {
        try {
            $data = ScanAccess::find($engine, $this->id);

            return ['scan' => $data['scan'] ?? null, 'report' => $data['report'] ?? null, 'history' => $data['history'] ?? [], 'unavailable' => false];
        } catch (EngineException $e) {
            report($e);

            return ['scan' => [], 'report' => null, 'history' => [], 'unavailable' => true];
        }
    }

    public function render(Engine $engine)
    {
        $data = $this->fetch($engine);
        abort_if($data['scan'] === null, 404);
        $scan = $data['scan'];
        $report = $data['report'] ?? [];
        $locale = app()->getLocale();
        $complete = $this->view === 'complete';

        $tools = [];
        $selected = null;
        if ($report !== []) {
            if ($complete && $this->section !== '') {
                $tools = array_values(array_filter(array_map(fn (string $t) => ReportData::tool($report, $t, $this->section, $locale, $this->device), ReportData::toolsOf($this->section))));
                $selected = collect($tools)->firstWhere('key', $this->tool) ?? ($tools[0] ?? null);
            } elseif (! $complete) {
                $tools = array_values(array_filter(array_map(fn (string $t) => ReportData::tool($report, $t, null, $locale, 'mobile'), ReportData::TOOL_ORDER)));
            }
        }

        // The simple report lists the first rules of each tool; the full one every rule of the tool being looked at.
        $shownKeys = $complete ? null : collect($tools)->flatMap(fn (array $t) => array_column(array_slice(array_values(array_filter($t['rules'], fn (array $r) => $r['status'] !== 'passed')), 0, self::SIMPLE_LIMIT), 'key'))->all();

        return view('scans::livewire.scan-show', [
            'scan' => $scan,
            'report' => $report,
            'history' => $data['history'],
            'chart' => ChartWindow::apply($data['history'], $this->range, $this->shift, $this->from, $this->to, $scan['id'] ?? null),
            'tags' => ScanTags::for($scan, true, $this->ownerName($scan), is_string($report['engineVersion'] ?? null) ? $report['engineVersion'] : null),
            'unavailable' => $data['unavailable'],
            'running' => in_array($scan['status'] ?? null, ['queued', 'running'], true),
            'tools' => $tools,
            'selected' => $selected,
            'detail' => $report === [] ? null : $this->openedRule($report, $shownKeys, $locale),
            'isAdmin' => ScanAccess::isAdministrator(),
            'complete' => $complete,
        ])->title($scan['host'] ?? __('Scan'));
    }
}
