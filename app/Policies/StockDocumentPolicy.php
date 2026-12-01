<?php

namespace App\Policies;

use App\CompanyContext;
use App\Models\StockDocument;
use App\Models\User;

class StockDocumentPolicy
{
    public function __construct(private CompanyContext $context) {}

    public function view(User $user, StockDocument $document): bool
    {
        return $this->context->membership?->user_id === $user->id && $this->context->company?->id === $document->company_id && $user->can('inventory.view') && $this->context->canAccessBranch($user, $document->branch_id);
    }

    public function post(User $user, StockDocument $document): bool
    {
        if (in_array($document->kind,['service_issue','service_return'],true)) {return $this->context->membership?->user_id===$user->id && $this->context->id()===$document->company_id && $this->context->canAccessBranch($user,$document->branch_id) && $user->can($document->kind==='service_issue'?'service.parts.consume':'service.parts.return');}
        if (in_array($document->kind, ['sale', 'sale_return'], true)) {
            return $this->context->membership?->user_id === $user->id && $this->context->id() === $document->company_id && $this->context->canAccessBranch($user, $document->branch_id) && $user->can($document->kind === 'sale' ? 'sales.post' : 'returns.post');
        }

        return $this->view($user, $document) && $user->can('products.view')
            && $user->can($document->kind === 'purchase' ? 'receipts.post' : ($document->kind === 'opening' ? 'inventory.opening.create' : 'inventory.adjust'))
            && ($document->kind === 'negative' || ($user->can('products.view_cost') && $user->can('inventory.view_valuation')));
    }

    public function reverse(User $user, StockDocument $document): bool
    {
        return ! in_array($document->kind, ['sale', 'sale_return','service_issue','service_return'], true) && $this->view($user, $document) && $user->can($document->kind === 'purchase' ? 'receipts.reverse' : 'inventory.reverse');
    }
}
