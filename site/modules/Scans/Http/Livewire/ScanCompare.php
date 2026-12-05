<?php

namespace Modules\Scans\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ScanAccess;

/** Two or three analyses side by side (the same site over time, or different sites): the scores of every pillar. */
#[Layout('core::layouts.app')]
class ScanCompare extends Component
{
    /** @var list<string> */
    #[Locked]
    public array $ids = [];

    public function mount(): void
    {
        $ids = array_values(array_unique(array_filter(explode(',', (string) request()->query('ids', '')), fn ($id) => preg_match('/^[0-9a-f]{32}$/', $id) === 1)));
        abort_if(count($ids) < 2 || count($ids) > ScanList::MAX_COMPARED, 404);
        $this->ids = $ids;
    }

    public function render(Engine $engine)
    {
        $scans = [];
        $unavailable = false;
        try {
            foreach ($this->ids as $id) {
                $found = ScanAccess::find($engine, $id);
                if ($found !== null && $found['scan']['status'] === 'done') {
                    $scans[] = $found['scan'];
                }
            }
        } catch (EngineException $e) {
            report($e);
            $unavailable = true;
        }
        // Somebody else's scan or an unfinished one is left out; with fewer than two there is nothing to compare.
        abort_if(! $unavailable && count($scans) < 2, 404);

        return view('scans::livewire.scan-compare', ['scans' => $scans, 'unavailable' => $unavailable])->title(__('Compare analyses'));
    }
}
