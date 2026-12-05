<?php

namespace Modules\Admin\Domain\Actions;

use Modules\Accounts\Domain\Models\User;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateSettings;
use Modules\Core\Events\AdminActionPerformed;

/** Chooses whether releases are installed by themselves at night: off (default), patches only, or everything. */
final class ChangeUpdateSettings
{
    public function __construct(private readonly UpdateSettings $settings) {}

    /** @throws UpdateRefused */
    public function __invoke(User $admin, string $mode): void
    {
        if (! in_array($mode, [UpdateSettings::OFF, UpdateSettings::PATCH, UpdateSettings::ALL], true)) {
            throw new UpdateRefused(__('Unknown choice.'));
        }
        $previous = $this->settings->mode();
        if ($previous === $mode) {
            return;
        }
        $this->settings->setMode($mode);
        AdminActionPerformed::dispatch($admin, 'system.update_mode_changed', null, null, $mode, ['from' => $previous]);
    }
}
