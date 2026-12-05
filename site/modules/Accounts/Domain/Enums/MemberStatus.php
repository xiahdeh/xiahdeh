<?php

namespace Modules\Accounts\Domain\Enums;

enum MemberStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    /** Signed up by themselves, waiting for an administrator to approve. */
    case Pending = 'pending';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Suspended => __('Suspended'),
            self::Pending => __('Waiting for approval'),
            self::Rejected => __('Refused'),
        };
    }

    /** Only an active account can sign in and use the application. */
    public function canUseApp(): bool
    {
        return $this === self::Active;
    }
}
