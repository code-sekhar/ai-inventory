<?php

namespace App\Policies;

use App\CompanyContext;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class FoundationPolicy
{
    public function __construct(private CompanyContext $context) {}

    public function manage(User $user, Model $record): bool
    {
        $permission = match (true) {
            $record instanceof StockLocation => 'locations.manage',
            $record instanceof Membership => 'members.manage',
            $record instanceof Invitation => 'invitations.manage',
            $record instanceof Role => 'roles.manage',
            default => null,
        };

        return $permission !== null
            && $this->context->membership?->user_id === $user->id
            && $record->company_id === $this->context->company?->id
            && $user->can($permission)
            && (! $record instanceof StockLocation || $this->context->canAccessBranch($user, $record->branch_id));
    }
}
