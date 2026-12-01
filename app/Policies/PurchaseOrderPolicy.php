<?php

namespace App\Policies;

use App\CompanyContext;
use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function __construct(private CompanyContext $context) {}

    public function view(User $user, PurchaseOrder $order): bool
    {
        return $this->context->company?->id === $order->company_id && $this->context->membership?->user_id === $user->id && $user->can('purchases.view') && $this->context->canAccessBranch($user, $order->branch_id);
    }
}
