<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->routeIs('products.*') ? ($this->isMethod('post') ? 'products.create' : 'products.update') : 'catalog.'.$this->route('section').'.manage';

        return app(CompanyContext::class)->company && $this->user()?->can($permission) && (! $this->routeIs('products.*') || $this->user()->can('products.view'));
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'code', 'sku', 'barcode'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'name' ? $value : mb_strtoupper($value)]);
            }
        }
        if (is_string($this->input('name'))) {
            $this->merge(['name_key' => mb_strtolower($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $company = app(CompanyContext::class)->id();
        $unique = fn (string $table, string $column) => Rule::unique($table, $column)->where('company_id', $company)->ignore($this->route('id'));
        if (! $this->routeIs('products.*')) {
            $section = $this->route('section');

            return [
                'name' => ['required', 'string', 'max:160'], 'name_key' => ['required', 'string', 'max:160', $unique($section, 'name_key')],
                'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', $unique($section, 'code')],
                'is_active' => ['required', 'boolean'],
                ...($section === 'units' ? ['quantity_precision' => ['required', 'integer', 'min:0', 'max:6']] : []),
            ];
        }
        $rules = [
            'name' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'],
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9_-]+$/', $unique('products', 'sku')],
            'barcode' => ['nullable', 'string', 'max:100', $unique('products', 'barcode')],
            'type' => ['required', Rule::in(['stock', 'serial', 'service'])],
            'selling_price' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'default_receipt_cost' => $this->user()->can('products.view_cost') ? ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,8})?$/'] : ['prohibited'],
            'low_stock_threshold' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'],
            'is_active' => ['required', 'boolean'], 'warranty_months' => ['nullable', 'integer', 'min:0', 'max:1200'],
        ];
        foreach (['category_id' => 'categories', 'brand_id' => 'brands', 'unit_id' => 'units'] as $key => $table) {
            $rules[$key] = ['required', 'integer', Rule::exists($table, 'id')->where('company_id', $company)];
        }

        return $rules;
    }
}
