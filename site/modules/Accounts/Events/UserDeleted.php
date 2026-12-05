<?php

namespace Modules\Accounts\Events;

/** An account was deleted. Its number may be given to a later account: nothing may keep pointing at it. */
final class UserDeleted
{
    public function __construct(public readonly int $userId) {}
}
