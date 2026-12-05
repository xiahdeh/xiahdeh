<?php

namespace Modules\Scans\Http\Livewire\Concerns;

use Livewire\Attributes\Url;
use Modules\Scans\Domain\Support\ReportData;

/**
 * A report page whose rules open in a side panel. The open rule is in the address (`?regle=opquast:135`) so the panel
 * survives a reload and can be shared; whatever the address says, only rules the page is showing can be opened.
 */
trait OpensRules
{
    #[Url(as: 'regle', except: '')]
    public string $rule = '';

    public function openRule(string $key): void
    {
        $this->rule = mb_substr($key, 0, 120);
    }

    public function closeRule(): void
    {
        $this->rule = '';
    }

    /**
     * The side panel content for the open rule, when it is one of `$shownKeys` (null: no panel).
     *
     * @param  array<string, mixed>  $report
     * @param  list<string>|null  $shownKeys  null = every rule of the report may be opened
     * @return ?array<string, mixed>
     */
    private function openedRule(array $report, ?array $shownKeys, string $locale): ?array
    {
        if ($this->rule === '' || ($shownKeys !== null && ! in_array($this->rule, $shownKeys, true))) {
            return null;
        }

        return ReportData::rule($report, $this->rule, $locale);
    }
}
