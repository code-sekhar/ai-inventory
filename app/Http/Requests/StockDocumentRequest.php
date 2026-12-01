<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! app(CompanyContext::class)->company || ! $user?->can('inventory.view')) {
            return false;
        }
        if ($this->routeIs('inventory.documents.reverse')) {
            return $user->can('inventory.reverse') || $user->can('receipts.reverse');
        }
        if ($this->routeIs('inventory.documents.post')) {
            return true;
        }
        $kind = $this->input('kind');

        return $user->can('products.view') && $user->can($kind === 'opening' ? 'inventory.opening.create' : 'inventory.adjust') && ($kind === 'negative' || ($user->can('products.view_cost') && $user->can('inventory.view_valuation')));
    }

    protected function prepareForValidation(): void
    {
        if ($this->routeIs('inventory.documents.store') && is_array($this->input('lines'))) {
            $lines = $this->input('lines');
            foreach ($lines as &$line) {
                if (! is_array($line) || ! is_array($line['serials'] ?? null)) {
                    continue;
                }
                foreach ($line['serials'] as &$serial) {
                    if (is_array($serial) && is_string($serial['number'] ?? null)) {
                        $serial['number'] = mb_strtoupper(trim($serial['number']));
                    }
                }
                unset($serial);
            }
            unset($line);
            $this->merge(['lines' => $lines]);
        }
    }

    public function rules(): array
    {
        if ($this->routeIs('inventory.documents.post')) {
            return [];
        }
        if ($this->routeIs('inventory.documents.reverse')) {
            return ['request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:1000']];
        }
        $company = app(CompanyContext::class)->id();
        $cost = $this->input('kind') === 'negative' ? ['prohibited'] : ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,8})?$/'];

        return [
            'kind' => ['required', Rule::in(['opening', 'positive', 'negative'])],
            'request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:1000'],
            'effective_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(app(CompanyContext::class)->company->timezone)->toDateString()],
            'location_id' => ['required', 'integer', Rule::exists('stock_locations', 'id')->where('company_id', $company)],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*' => ['array:product_id,quantity,unit_cost,serials,restore_reversed_serials'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('company_id', $company)],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'],
            'lines.*.unit_cost' => $cost,
            'lines.*.serials' => ['present', 'array', 'max:200'],
            'lines.*.serials.*' => ['array:number,cost'],
            'lines.*.serials.*.number' => ['required', 'string', 'min:1', 'max:120'],
            'lines.*.serials.*.cost' => $cost,
            'lines.*.restore_reversed_serials' => ['sometimes', 'boolean'],
        ];
    }
}
