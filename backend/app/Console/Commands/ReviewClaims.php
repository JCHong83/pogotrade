<?php

namespace App\Console\Commands;

use App\Claims\ClaimService;
use App\Enums\ClaimStatus;
use App\Models\CompanyClaim;
use Illuminate\Console\Command;

/** Until the admin dashboard (Phase 8): list and decide company claims from the terminal. */
class ReviewClaims extends Command
{
    protected $signature = 'claims:review
        {claim? : Claim id to decide; without it, pending claims are listed}
        {--approve : Make the claimant the owner}
        {--reject : Decline the request}';

    protected $description = 'List pending company claims, or approve / reject one';

    public function handle(ClaimService $claims): int
    {
        if (! $this->argument('claim')) {
            $pending = CompanyClaim::with(['company', 'user'])->where('status', ClaimStatus::Pending)->oldest()->get();
            $this->table(
                ['Id', 'Company', 'Website', 'Claimant', 'Message', 'Sent'],
                $pending->map(fn (CompanyClaim $c) => [
                    $c->id, $c->company->name, $c->company->website_domain, $c->user->email,
                    str($c->message)->limit(60), $c->created_at?->diffForHumans(),
                ]),
            );

            return self::SUCCESS;
        }

        $claim = CompanyClaim::where('status', ClaimStatus::Pending)->find($this->argument('claim'));
        if (! $claim) {
            $this->error('No pending claim with that id.');

            return self::FAILURE;
        }

        if ($this->option('approve') === $this->option('reject')) {
            $this->error('Pass either --approve or --reject.');

            return self::FAILURE;
        }

        $this->option('approve') ? $claims->approve($claim) : $claims->reject($claim);
        $this->info("Claim {$claim->id} ".($this->option('approve') ? 'approved' : 'rejected').'; the claimant has been emailed.');

        return self::SUCCESS;
    }
}
