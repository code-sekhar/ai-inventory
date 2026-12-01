<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(CompanyContext::class)->company && $this->user()?->can($this->routeIs('products.*') ? 'products.view' : 'inventory.view');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:160'], 'sort' => ['nullable', Rule::in(['newest', 'oldest', 'name', 'sku'])],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'in_stock', 'adjusted_out', 'draft', 'posted', 'reversed'])],
            'type' => ['nullable', Rule::in(['stock', 'serial', 'service'])],
            'kind' => ['nullable', Rule::in(['opening', 'positive', 'negative', 'purchase', 'reversal'])],
            'location_id' => ['nullable', 'integer', Rule::exists('stock_locations', 'id')->where('company_id', app(CompanyContext::class)->id())],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('company_id', app(CompanyContext::class)->id())],
        ];
    }
}
