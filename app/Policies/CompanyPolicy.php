<?php

namespace App\Policies;

use App\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function __construct(private CompanyContext $context) {}

    public function update(User $user, Company $company): bool
    {
        return $this->context->company?->id === $company->id
            && $user->companies()->where('companies.id', $company->id)->exists()
            && $user->can('company.manage');
    }

    public function manageBranch(User $user, Company $company, Branch $branch): bool
    {
        return $this->context->company?->id === $company->id
            && $branch->company_id === $company->id
            && $user->can('branches.manage')
            && $this->context->canAccessBranch($user, $branch->id);
    }
}
