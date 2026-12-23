<?php

namespace App\Models;

use App\Enums\RemovalStatus;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;

/**
 * A request to take down an unclaimed listing, from someone without an
 * account. Reviewed in the admin dashboard; the requester is emailed.
 *
 * @property RemovalStatus $status
 */
class RemovalRequest extends Model implements HasLocalePreference
{
    use Notifiable;

    /** Who is asking, relative to the company. */
    public const RELATIONSHIPS = ['owner', 'employee', 'representative', 'other'];

    protected $fillable = ['name', 'email', 'relationship', 'reason', 'locale', 'company_name'];

    protected function casts(): array
    {
        return ['status' => RemovalStatus::class, 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function preferredLocale(): string
    {
        return $this->locale;
    }

    public function routeNotificationForMail(): string
    {
        return $this->email;
    }
}
