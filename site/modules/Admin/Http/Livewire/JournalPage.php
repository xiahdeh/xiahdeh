<?php

namespace Modules\Admin\Http\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Admin\Domain\Models\AdminLog;
use Modules\Core\Support\Concerns\ForAdministrators;
use Modules\Core\Support\Concerns\Paginates;

/** Administration > Journal: who did what, when and from where. Read-only; nothing here can be edited or erased. */
#[Layout('core::layouts.app')]
class JournalPage extends Component
{
    use ForAdministrators;
    use Paginates;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->administratorsOnly();
        $this->normalizePaging();
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function render()
    {
        $this->administratorsOnly();
        $query = AdminLog::query()
            ->when(trim($this->search) !== '', function (Builder $q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn (Builder $w) => $w->where('action', 'like', $like)->orWhere('admin_label', 'like', $like)->orWhere('subject_label', 'like', $like));
            })
            ->orderByDesc('id');

        $total = $query->count();
        $this->clampPage($total);
        $logs = $query->forPage($this->page, $this->perPage)->get();

        return view('admin::livewire.journal', ['logs' => $logs, 'total' => $total])->title(__('Journal'));
    }
}
