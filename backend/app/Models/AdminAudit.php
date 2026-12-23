<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change made in the admin panel: who changed what, and when (GDPR Art. 5(2)).
 * Written by App\Filament\AdminAuditor; never edited.
 *
 * @property ?int $user_id
 * @property string $action
 * @property string $subject_type
 * @property ?int $subject_id
 * @property ?string $subject_label
 * @property array<string, mixed>|null $changes
 * @property ?string $ip_address
 * @property Carbon $created_at
 */
class AdminAudit extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
