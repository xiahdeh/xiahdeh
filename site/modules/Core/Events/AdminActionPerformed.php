<?php

namespace Modules\Core\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something sensitive was done from the Administration (role changed, account deleted, credits adjusted…). The
 * administration module keeps the journal; modules only say what happened and never read the journal.
 */
final class AdminActionPerformed
{
    use Dispatchable;

    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly Authenticatable $admin,
        public readonly string $action,
        public readonly ?string $subjectType = null,
        public readonly ?int $subjectId = null,
        public readonly ?string $subjectLabel = null,
        public readonly array $details = [],
    ) {}
}
