<?php

namespace App\Policies;

use App\CompanyContext;
use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function __construct(private CompanyContext $context) {}

    public function view(User $user, Product $product): bool
    {
        return $this->context->membership?->user_id === $user->id && $this->context->company?->id === $product->company_id && $user->can('products.view');
    }

    public function update(User $user, Product $product): bool
    {
        return $this->view($user, $product) && $user->can('products.update');
    }
}
