<?php

namespace App\Models;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company reporting another for spam or abuse in a thread; reviewed in the
 * admin moderation queue.
 *
 * @property ReportReason $reason
 * @property ReportStatus $status
 */
class Report extends Model
{
    protected $fillable = ['reason', 'details'];

    protected function casts(): array
    {
        return ['reason' => ReportReason::class, 'status' => ReportStatus::class, 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Company, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'reporter_company_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function reported(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'reported_company_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reporterUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
