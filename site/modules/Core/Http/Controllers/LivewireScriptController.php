<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\Request;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

/**
 * Serves Livewire's JavaScript. The page that asks for it says which build it needs (the member app asks for the
 * CSP build in strict mode, the back-office for the standard one) through the "-csp" suffix of the `id` it puts in the
 * URL; this route would otherwise decide from the configuration alone, which is the same for every page.
 */
class LivewireScriptController
{
    public function __invoke(Request $request)
    {
        config(['livewire.csp_safe' => str_ends_with((string) $request->query('id'), '-csp')]);

        return app(FrontendAssets::class)->returnJavaScriptAsFile();
    }
}
