<?php

namespace App\Policies;

use App\CompanyContext;
use App\Models\SalesInvoice;
use App\Models\User;

class SalesInvoicePolicy
{
    public function __construct(private CompanyContext $context) {}

    public function view(User $actor, SalesInvoice $sale): bool
    {
        return $this->context->membership?->user_id === $actor->id && $this->context->company?->id === $sale->company_id && $actor->can('sales.view') && $this->context->canAccessBranch($actor, $sale->branch_id);
    }
}
