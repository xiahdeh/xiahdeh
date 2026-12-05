<?php

namespace Modules\Core\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;

/** A signed-in member chose an interface language. The accounts module keeps it with the member. */
final class LocaleChanged
{
    use Dispatchable;

    public function __construct(public readonly Authenticatable $user, public readonly string $locale) {}
}
