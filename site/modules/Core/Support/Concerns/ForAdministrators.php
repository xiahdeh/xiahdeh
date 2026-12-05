<?php

namespace Modules\Core\Support\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * Administration pages of the member application. The route already asks for the role, but Livewire calls come back
 * through a generic endpoint: the component's level is checked again on EVERY request (Livewire runs the trait's
 * `boot` hook before mount and before any action), so a forgotten check in a new action cannot open it. Actions that
 * need more than the page's level (an administrator action on a moderators' page) still call administratorsOnly().
 */
trait ForAdministrators
{
    /** Livewire hook of this trait: runs on the first render and on every later call of the component. */
    public function bootForAdministrators(): void
    {
        Gate::authorize($this->administrationAbility());
    }

    /** The level of the whole page: "administer" (default, the safest) or "moderate". */
    protected function administrationAbility(): string
    {
        return 'administer';
    }

    /** Administrators only: roles, deletion, settings, billing, announcements, journal. */
    protected function administratorsOnly(): void
    {
        Gate::authorize('administer');
    }

    /** Administrators and moderators: validate members, verify Bubbles, handle reports. */
    protected function moderatorsOnly(): void
    {
        Gate::authorize('moderate');
    }
}
