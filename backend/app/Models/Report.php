<?php

namespace App\Models;

use App\Enums\ReportReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company reporting another for spam or abuse in a thread; reviewed in the
 * admin moderation queue (Phase 8).
 *
 * @property ReportReason $reason
 */
class Report extends Model
{
    protected $fillable = ['reason', 'details'];

    protected function casts(): array
    {
        return ['reason' => ReportReason::class];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
