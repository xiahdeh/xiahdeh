<?php

namespace Modules\Core\Support\Concerns;

use Livewire\Attributes\Url;

/**
 * Paging for a Livewire list: 100 per page by default, and the person may choose another size on the spot. The page and the
 * size are in the address (`?page=2&par=50`), so a reload or a shared link shows the same page. Show it with `<x-ui::pager>`.
 */
trait Paginates
{
    public const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    public const DEFAULT_PER_PAGE = 100;

    #[Url(as: 'page', except: 1)]
    public int $page = 1;

    #[Url(as: 'par', except: self::DEFAULT_PER_PAGE)]
    public int $perPage = self::DEFAULT_PER_PAGE;

    /** Brings back values typed in the address to what is allowed. */
    protected function normalizePaging(): void
    {
        $this->perPage = in_array($this->perPage, self::PER_PAGE_OPTIONS, true) ? $this->perPage : self::DEFAULT_PER_PAGE;
        $this->page = max(1, $this->page);
    }

    public function updatedPerPage(): void
    {
        $this->normalizePaging();
        $this->page = 1;
        $this->pagingChanged();
    }

    public function goTo(int $page): void
    {
        $this->page = max(1, $page);
        $this->pagingChanged();
    }

    /** A page beyond the last one (rows were deleted meanwhile) goes back to the last page. */
    protected function clampPage(int $total): void
    {
        $this->page = min($this->page, max(1, (int) ceil($total / $this->perPage)));
    }

    /** What a list does when the page changes (the selected rows are forgotten, for instance). */
    protected function pagingChanged(): void {}
}
