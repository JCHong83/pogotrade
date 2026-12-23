<?php

namespace App\Moderation;

use App\Enums\CompanyRole;
use App\Enums\ConversationStatus;
use App\Enums\ReportStatus;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Report;
use App\Models\User;
use App\Notifications\CompanyModerated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * What the platform team decides about companies: verifying them, suspending
 * and reinstating them, and settling reports. The company's owners are told
 * by email, in their language.
 */
class Moderation
{
    public function verify(Company $company, User $admin): void
    {
        $company->forceFill(['verified_at' => now(), 'verified_by' => $admin->id])->save();
        $this->tellOwners($company, CompanyModerated::VERIFIED);
    }

    public function unverify(Company $company): void
    {
        $company->forceFill(['verified_at' => null, 'verified_by' => null])->save();
    }

    /**
     * Hide the company from the directory and stop it from writing. Contact
     * requests it sent that are still waiting are withdrawn (declined quietly).
     */
    public function suspend(Company $company, User $admin, string $reason): void
    {
        DB::transaction(function () use ($company, $reason) {
            $company->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason])->save();

            Conversation::where('initiator_company_id', $company->id)
                ->where('status', ConversationStatus::Pending)
                ->update(['status' => ConversationStatus::Declined, 'responded_at' => now()]);
        });

        $this->tellOwners($company, CompanyModerated::SUSPENDED, $reason);
    }

    public function reinstate(Company $company): void
    {
        $company->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        $this->tellOwners($company, CompanyModerated::REINSTATED);
    }

    public function dismiss(Report $report, User $admin, ?string $note = null): void
    {
        $this->close($report, ReportStatus::Dismissed, $admin, $note);
    }

    public function resolve(Report $report, User $admin, ?string $note = null): void
    {
        $this->close($report, ReportStatus::Resolved, $admin, $note);
    }

    /** Suspend the reported company; every open report against it is resolved with it. */
    public function suspendReported(Report $report, User $admin, string $reason): void
    {
        $company = $report->reported;
        $this->suspend($company, $admin, $reason);

        Report::where('reported_company_id', $company->id)->where('status', ReportStatus::Open)->get()
            ->each(fn (Report $r) => $this->close($r, ReportStatus::Resolved, $admin, $reason));
    }

    private function close(Report $report, ReportStatus $status, User $admin, ?string $note): void
    {
        $report->forceFill([
            'status' => $status,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'resolution' => $note,
        ])->save();
    }

    private function tellOwners(Company $company, string $kind, ?string $reason = null): void
    {
        $owners = $company->members()->wherePivot('role', CompanyRole::Owner->value)->get();
        Notification::send($owners, new CompanyModerated($company, $kind, $reason));
    }
}
