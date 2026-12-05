<?php

namespace Modules\Accounts\Events;

/**
 * An account is about to be deleted. Modules that keep data of this user delete it in a listener: if one fails (an
 * exception), the account is kept, so no data is left behind with no owner.
 */
final class UserDeleting
{
    public function __construct(public readonly int $userId) {}
}
