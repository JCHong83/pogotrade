<?php

namespace App\Models;

use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request by a user to take over an imported company profile.
 *
 * @property ClaimMethod $method
 * @property ClaimStatus $status
 */
class CompanyClaim extends Model
{
    protected $fillable = ['method', 'status', 'message'];

    protected function casts(): array
    {
        return [
            'method' => ClaimMethod::class,
            'status' => ClaimStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
