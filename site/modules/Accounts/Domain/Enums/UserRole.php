<?php

namespace Modules\Accounts\Domain\Enums;

enum UserRole: string
{
    case Member = 'member';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Member => __('User'),
            self::Admin => __('Administrator'),
        };
    }
}
