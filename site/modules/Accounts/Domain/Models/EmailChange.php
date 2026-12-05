<?php

namespace Modules\Accounts\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A requested change of the sign-in e-mail, waiting for the click in the message sent to the NEW address.
 *
 * @property int $id
 * @property int $user_id
 * @property string $new_email
 * @property string $token_hash
 * @property Carbon $expires_at
 */
class EmailChange extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
