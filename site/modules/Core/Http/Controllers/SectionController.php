<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Modules\Core\Support\Tabs;

/** "/reglages" and "/administration" open the first tab of their section (the tabs are filled by the modules). */
class SectionController
{
    public function __invoke(Tabs $tabs, string $group): RedirectResponse
    {
        $first = $tabs->first($group);
        abort_if($first === null, 404);

        return redirect()->route($first['route']);
    }
}
