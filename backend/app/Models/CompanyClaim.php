<?php

namespace App\Models;

use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A request by a user to take over an imported company profile.
 *
 * `message` holds the claimant's role at the company.
 *
 * @property ClaimMethod $method
 * @property ClaimStatus $status
 * @property ?string $first_name
 * @property ?string $last_name
 * @property ?string $company_email
 * @property ?Carbon $company_email_sent_at
 * @property ?Carbon $company_email_verified_at
 * @property ?string $registration_document
 * @property ?string $id_document
 */
class CompanyClaim extends Model
{
    protected $fillable = [
        'method', 'status', 'message', 'first_name', 'last_name', 'company_email',
        'vat_number', 'registration_number',
    ];

    protected function casts(): array
    {
        return [
            'method' => ClaimMethod::class,
            'status' => ClaimStatus::class,
            'reviewed_at' => 'datetime',
            'company_email_sent_at' => 'datetime',
            'company_email_verified_at' => 'datetime',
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

    public function claimantName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('claims.documents.disk'));
    }

    public function hasDocuments(): bool
    {
        return $this->registration_document !== null || $this->id_document !== null;
    }

    /** Removes the uploaded files; the claim itself stays. */
    public function deleteDocuments(): void
    {
        if ($this->hasDocuments()) {
            self::disk()->deleteDirectory("claims/{$this->id}");
            $this->forceFill(['registration_document' => null, 'id_document' => null])->save();
        }
    }

    /**
     * Deletes the files of these claims before the rows go by cascade, which
     * fires no model events.
     *
     * @param  Builder<CompanyClaim>  $claims
     */
    public static function deleteFilesOf(Builder $claims): void
    {
        $disk = self::disk();
        $claims->where(fn ($q) => $q->whereNotNull('registration_document')->orWhereNotNull('id_document'))
            ->pluck('id')
            ->each(fn (int $id) => $disk->deleteDirectory("claims/{$id}"));
    }
}
