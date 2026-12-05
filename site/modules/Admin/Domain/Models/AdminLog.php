<?php

namespace Modules\Admin\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property ?int $admin_id
 * @property ?string $admin_label
 * @property string $action
 * @property ?string $subject_type
 * @property ?int $subject_id
 * @property ?string $subject_label
 * @property ?array<string, mixed> $details
 * @property ?string $ip
 * @property Carbon $created_at
 */
class AdminLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }
}
