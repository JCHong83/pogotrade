<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    /** See the editable (unpublished) version: any member. */
    public function manage(User $user, Company $company): bool
    {
        return $company->roleOf($user) !== null;
    }

    /** Change the profile and its products: owners and admins. */
    public function update(User $user, Company $company): bool
    {
        return (bool) $company->roleOf($user)?->canEdit();
    }

    /** Invite people and cancel invitations: owners and admins (TeamService sets the finer rules). */
    public function manageTeam(User $user, Company $company): bool
    {
        return (bool) $company->roleOf($user)?->canEdit();
    }

    /** Subscribe, change payment details, see invoices: owners. */
    public function billing(User $user, Company $company): bool
    {
        return $company->roleOf($user) === CompanyRole::Owner;
    }

    public function delete(User $user, Company $company): bool
    {
        return $company->roleOf($user) === CompanyRole::Owner;
    }
}
