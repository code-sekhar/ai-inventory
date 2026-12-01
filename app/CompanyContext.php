<?php

namespace App;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CompanyContext
{
    public ?Company $company = null;

    public ?Membership $membership = null;

    public ?Branch $branch = null;

    public function id(): int
    {
        abort_unless($this->company, 403, 'Select a company first.');

        return $this->company->id;
    }

    public function branches(User $user): Builder
    {
        $query = Branch::where('company_id', $this->id());
        if (! $user->hasRole('Owner')) {
            $query->whereIn('id', $this->membership->branches()->select('branches.id'));
        }

        return $query;
    }

    public function canAccessBranch(User $user, int $branchId): bool
    {
        return $this->company && $this->branches($user)->whereKey($branchId)->exists();
    }
}
