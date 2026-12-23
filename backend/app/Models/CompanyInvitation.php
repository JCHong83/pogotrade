<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation to join a company's team. Only the user whose verified email
 * matches can accept it, so the link in the email carries no secret.
 *
 * @property CompanyRole $role
 * @property Carbon $expires_at
 */
class CompanyInvitation extends Model
{
    protected $fillable = ['email', 'role', 'expires_at'];

    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * @param  Builder<CompanyInvitation>  $query
     * @return Builder<CompanyInvitation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    /**
     * Open invitations for a user's (verified) email address.
     *
     * @param  Builder<CompanyInvitation>  $query
     * @return Builder<CompanyInvitation>
     */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return $user->hasVerifiedEmail()
            ? $query->active()->where('email', mb_strtolower($user->email))
            : $query->whereRaw('false');
    }
}
