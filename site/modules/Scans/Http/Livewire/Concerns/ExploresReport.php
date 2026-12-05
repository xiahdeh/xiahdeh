<?php

namespace Modules\Scans\Http\Livewire\Concerns;

use Livewire\Attributes\Url;
use Modules\Scans\Domain\Support\ReportData;

/**
 * The part of a report page where one looks into the analysis: pick a sub-pillar (it opens full screen, closing it goes back to the
 * overview), then one of its tools, the device for PageSpeed and which rules to list. A visitor (or an administrator looking as a
 * client) sees at most SIMPLE_LIMIT rules per list. Needs OpensRules (a rule panel closes when the choice changes).
 */
trait ExploresReport
{
    /** How many rules a visitor sees, whatever the tool and the filter. */
    public const SIMPLE_LIMIT = 5;

    public const FILTERS = ['failed', 'passed', 'neutral', 'all'];

    #[Url(as: 'section', except: '')]
    public string $section = '';

    #[Url(as: 'outil', except: '')]
    public string $tool = '';

    #[Url(as: 'appareil', except: 'mobile')]
    public string $device = 'mobile';

    #[Url(as: 'filtre', except: 'failed')]
    public string $filter = 'failed';

    /** Opens a sub-pillar (full screen), on its first tool. */
    public function setSection(string $section): void
    {
        $this->section = $section;
        $this->tool = '';
        $this->rule = '';
        $this->normalizeExplorer();
    }

    /** Closes the sub-pillar: back to the overview. */
    public function closeSection(): void
    {
        $this->section = '';
        $this->tool = '';
        $this->rule = '';
    }

    public function setTool(string $tool): void
    {
        $this->tool = $tool;
        $this->rule = '';
        $this->normalizeExplorer();
    }

    public function setDevice(string $device): void
    {
        $this->device = $device;
        $this->rule = '';
        $this->normalizeExplorer();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->rule = '';
        $this->normalizeExplorer();
    }

    /** Whatever the address says, a value outside the known ones falls back to the default. */
    protected function normalizeExplorer(): void
    {
        $this->section = in_array($this->section, ReportData::SUB_PILLARS, true) ? $this->section : '';
        $this->tool = in_array($this->tool, ReportData::TOOL_ORDER, true) ? $this->tool : '';
        $this->device = $this->device === 'desktop' ? 'desktop' : 'mobile';
        $this->filter = in_array($this->filter, self::FILTERS, true) ? $this->filter : 'failed';
    }

    /**
     * The tools of the chosen sub-pillar, the one being looked at and, when the rules are limited (`$limit`), the only rules that
     * may open in the side panel (the ones listed).
     *
     * @param  array<string, mixed>  $report
     * @return array{tools: list<array<string, mixed>>, selected: ?array<string, mixed>, shownKeys: ?list<string>}
     */
    private function explore(array $report, string $locale, ?int $limit): array
    {
        $tools = [];
        if ($report !== [] && $this->section !== '') {
            $tools = array_values(array_filter(array_map(fn (string $t) => ReportData::tool($report, $t, $this->section, $locale, $this->device), ReportData::toolsOf($this->section))));
        }
        $selected = collect($tools)->firstWhere('key', $this->tool) ?? ($tools[0] ?? null);

        $shownKeys = null;
        if ($limit !== null) {
            $listed = ReportData::filter($selected['rules'] ?? [], $this->filter);
            $shownKeys = array_column(array_slice($listed, 0, $limit), 'key');
        }

        return ['tools' => $tools, 'selected' => $selected, 'shownKeys' => $shownKeys];
    }
}
