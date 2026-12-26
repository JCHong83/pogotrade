<?php

namespace App\Privacy;

use App\Enums\ClaimStatus;
use App\Enums\RemovalStatus;
use App\Enums\ReportStatus;
use App\Models\AdminAudit;
use App\Models\CompanyClaim;
use App\Models\ImportRun;
use App\Models\RemovalRequest;
use App\Models\Report;
use Illuminate\Support\Facades\DB;

/**
 * Removes personal data that is no longer needed, after the periods in
 * config/retention.php. Records stay where they prove what happened; only
 * the personal parts are blanked.
 */
class Retention
{
    /** @return array<string, int> what was cleaned, per kind */
    public function prune(): array
    {
        return [
            'removal_requests' => $this->removalRequests(),
            'claim_messages' => $this->claimMessages(),
            'claim_documents' => $this->claimDocuments(),
            'reports' => $this->reports(),
            'import_error_files' => $this->importErrorFiles(),
            'expired_sessions' => $this->expiredSessions(),
            'admin_audits' => AdminAudit::where('created_at', '<', now()->subMonths((int) config('retention.admin_audits_months')))->delete(),
        ];
    }

    private function removalRequests(): int
    {
        // Never confirmed by the requester: nothing was decided, so nothing to keep.
        $unconfirmed = RemovalRequest::where('status', RemovalStatus::Unconfirmed)
            ->where('created_at', '<', now()->subDays((int) config('retention.unconfirmed_removal_requests_days')))
            ->delete();

        return $unconfirmed + RemovalRequest::whereIn('status', [RemovalStatus::Removed, RemovalStatus::Rejected])
            ->where('reviewed_at', '<', now()->subMonths((int) config('retention.removal_requests_months')))
            ->where('email', '!=', '')
            ->update(['name' => '', 'email' => '', 'reason' => '', 'updated_at' => now()]);
    }

    private function claimMessages(): int
    {
        return CompanyClaim::where('status', '!=', ClaimStatus::Pending)
            ->where('reviewed_at', '<', now()->subMonths((int) config('retention.claim_messages_months')))
            ->where(fn ($q) => $q->whereNotNull('message')->orWhereNotNull('first_name')->orWhereNotNull('company_email')
                ->orWhereNotNull('vat_number')->orWhereNotNull('registration_number'))
            ->update([
                'message' => null, 'first_name' => null, 'last_name' => null, 'company_email' => null,
                'vat_number' => null, 'registration_number' => null, 'updated_at' => now(),
            ]);
    }

    /** Registry extracts and identity documents, soon after the decision. */
    private function claimDocuments(): int
    {
        $claims = CompanyClaim::where('status', '!=', ClaimStatus::Pending)
            ->where('reviewed_at', '<', now()->subDays((int) config('retention.claim_documents_days')))
            ->where(fn ($q) => $q->whereNotNull('registration_document')->orWhereNotNull('id_document'))
            ->get();

        $claims->each(fn (CompanyClaim $claim) => $claim->deleteDocuments());

        return $claims->count();
    }

    private function reports(): int
    {
        return Report::where('status', '!=', ReportStatus::Open)
            ->where('reviewed_at', '<', now()->subMonths((int) config('retention.reports_months')))
            ->where(fn ($q) => $q->whereNotNull('details')->orWhereNotNull('resolution'))
            ->update(['details' => null, 'resolution' => null, 'updated_at' => now()]);
    }

    private function importErrorFiles(): int
    {
        $runs = ImportRun::whereNotNull('error_file')
            ->where('finished_at', '<', now()->subDays((int) config('retention.import_error_files_days')))
            ->get();

        foreach ($runs as $run) {
            if (is_file((string) $run->getAttribute('error_file'))) {
                unlink((string) $run->getAttribute('error_file'));
            }
            $run->update(['error_file' => null]);
        }

        return $runs->count();
    }

    /** Signed-out and timed-out sessions, with their IP address and browser. */
    private function expiredSessions(): int
    {
        if (config('session.driver') !== 'database') {
            return 0; // other stores expire sessions themselves
        }

        return DB::table((string) config('session.table'))
            ->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->delete();
    }
}
