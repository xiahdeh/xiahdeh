<?php

namespace Modules\Accounts\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Modules\Accounts\Domain\Actions\ConfirmEmailChange;

/** The link of the confirmation e-mail: signed-in owner only (the sign-in page sends them back here), then back to the account page with a message. */
final class ConfirmEmailController
{
    public function __invoke(string $token, ConfirmEmailChange $confirm): RedirectResponse
    {
        $changed = $confirm(auth()->user(), $token);

        return redirect()->route('account.settings')
            ->with('toast', $changed ? __('Your sign-in e-mail was changed.') : __('This link is not valid any more. Ask for a new one from your account page.'))
            ->with('toast_type', $changed ? 'success' : 'error');
    }
}
