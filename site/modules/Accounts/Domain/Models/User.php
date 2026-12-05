<?php

namespace Modules\Accounts\Domain\Models;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Factories\UserFactory;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property ?string $locale
 * @property string $password
 * @property UserRole $role
 * @property MemberStatus $status
 * @property bool $two_factor_email
 * @property ?array<string, array<string, bool>> $notification_prefs
 * @property ?Carbon $last_login_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class User extends Authenticatable implements HasLocalePreference
{
    use HasFactory;
    use Notifiable;

    protected $guarded = ['id', 'role', 'status'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => MemberStatus::class,
            'two_factor_email' => 'boolean',
            'notification_prefs' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * A new account takes the lowest free number: 1, 2, 3... without holes. Safe because deleting an account deletes
     * everything that pointed at its number (see UserDeleting).
     */
    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            if ($user->getKey() === null) {
                $user->setAttribute($user->getKeyName(), self::lowestFreeId());
            }
        });
    }

    private static function lowestFreeId(): int
    {
        if ((int) DB::table('users')->min('id') !== 1) {
            return 1;
        }

        return (int) DB::table('users as a')
            ->leftJoin('users as b', 'b.id', '=', DB::raw('a.id + 1'))
            ->whereNull('b.id')
            ->min(DB::raw('a.id + 1'));
    }

    protected static function newFactory()
    {
        return UserFactory::new();
    }

    /** E-mails are written in the user's own language. */
    public function preferredLocale(): ?string
    {
        return $this->locale ?: null;
    }

    /** Whether this user wants to be told of a kind of event through a channel ("app" = the bell, "email"). Never chosen = yes. */
    public function wantsNotification(string $category, string $channel): bool
    {
        return (bool) ($this->notification_prefs[$category][$channel] ?? true);
    }

    public function setNotificationPreference(string $category, string $channel, bool $enabled): void
    {
        $prefs = $this->notification_prefs ?? [];
        $prefs[$category][$channel] = $enabled;
        $this->forceFill(['notification_prefs' => $prefs])->save();
    }

    public function isAdministrator(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** May open the Administration (administrators only for now; kept as its own gate for a later "moderator" role). */
    public function canModerate(): bool
    {
        return $this->isAdministrator() && $this->status !== MemberStatus::Suspended;
    }

    public function canUseApp(): bool
    {
        return $this->status->canUseApp();
    }

    /** Photo URL, or null (initials are shown instead). No avatar upload yet. */
    public function avatarUrl(): ?string
    {
        return null;
    }
}
