<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchasingRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! app(CompanyContext::class)->company || ! $this->user()) {
            return false;
        }
        $section = $this->route('section');
        $action = $this->route('action');
        $permission = match ($section) {
            'suppliers' => 'suppliers.manage',
            'orders' => $action ? ($action === 'confirm' ? 'purchases.confirm' : 'purchases.close') : ($this->isMethod('put') ? 'purchases.update' : 'purchases.create'),
            'receipts' => $action === 'reverse' ? 'receipts.reverse' : ($action === 'post' ? 'receipts.post' : 'receipts.create'),
            'bills' => 'supplier-bills.'.($action ?? 'create'),
            'payments' => $action === 'allocate' ? 'supplier-allocations.create' : 'supplier-payments.'.($action ?? 'create'),
            'allocations' => 'supplier-allocations.reverse', default => null
        };

        return $permission && $this->user()->can($permission);
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'reference'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtoupper(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $section = $this->route('section');
        $action = $this->route('action');
        $decimal = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,8})?$/'];
        $quantity = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'];
        $money = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'];
        $company = app(CompanyContext::class)->id();
        $exists = fn (string $table) => ['required', 'integer', Rule::exists($table, 'id')->where('company_id', $company)];
        $request = ['request_key' => ['required', 'uuid']];
        if ($action) {
            if (in_array($action, ['close', 'cancel', 'void', 'reverse'], true)) {
                return ['reason' => ['required', 'string', 'max:1000'], ...($section === 'receipts' ? $request : [])];
            }
            if ($action === 'allocate') {
                return [...$request, 'supplier_bill_id' => $exists('supplier_bills'), 'amount' => $money];
            }

            return [];
        }
        if ($section === 'suppliers') {
            return ['code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('suppliers', 'code')->where('company_id', $company)->ignore($this->route('id'))], 'name' => ['required', 'string', 'max:200'], 'contact_person' => ['nullable', 'string', 'max:160'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:1000'], 'tax_identifier' => ['nullable', 'string', 'max:100'], 'payment_terms' => ['nullable', 'string', 'max:500'], 'is_active' => ['required', 'boolean'], 'opening_balance' => ['prohibited']];
        }
        $date = ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(app(CompanyContext::class)->company->timezone)->toDateString()];
        $lines = ['lines' => ['required', 'array', 'min:1', 'max:50']];
        if ($section === 'orders') {
            return [...$request, 'supplier_id' => $exists('suppliers'), 'location_id' => $exists('stock_locations'), 'reference' => ['required', 'string', 'max:80'], 'order_date' => $date, 'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:order_date'], 'notes' => ['nullable', 'string', 'max:5000'], 'version' => [$this->isMethod('put') ? 'required' : 'nullable', 'integer', 'min:1'], ...$lines, 'lines.*' => ['array:product_id,quantity,unit_cost'], 'lines.*.product_id' => [...$exists('products'), 'distinct'], 'lines.*.quantity' => $quantity, 'lines.*.unit_cost' => $decimal];
        }
        if ($section === 'receipts') {
            return [...$request, 'purchase_order_id' => $exists('purchase_orders'), 'effective_date' => $date, 'reason' => ['required', 'string', 'max:1000'], ...$lines, 'lines.*' => ['array:purchase_order_line_id,quantity,unit_cost,serials,restore_reversed_serials'], 'lines.*.restore_reversed_serials' => ['sometimes', 'boolean'],
                'lines.*.purchase_order_line_id' => [...$exists('purchase_order_lines'), 'distinct'], 'lines.*.quantity' => $quantity, 'lines.*.unit_cost' => ['nullable', ...array_slice($decimal, 1)], 'lines.*.serials' => ['present', 'array', 'max:200'], 'lines.*.serials.*' => ['array:number,cost'], 'lines.*.serials.*.number' => ['required', 'string', 'max:120'], 'lines.*.serials.*.cost' => $decimal];
        }
        if ($section === 'bills') {
            return [...$request, 'edit_token' => [$this->isMethod('put') ? 'required' : 'nullable', 'string', 'size:64'], 'purchase_order_id' => $exists('purchase_orders'), 'reference' => ['required', 'string', 'max:100'], 'invoice_date' => $date, 'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:invoice_date'], ...$lines, 'lines.*' => ['array:receipt_portion_id,quantity,unit_cost'], 'lines.*.receipt_portion_id' => [...$exists('receipt_portions'), 'distinct'], 'lines.*.quantity' => $quantity, 'lines.*.unit_cost' => $decimal];
        }
        if ($section === 'payments') {
            return [...$request, 'supplier_id' => $exists('suppliers'), 'branch_id' => $exists('branches'), 'payment_date' => $date, 'amount' => $money, 'method' => ['required', Rule::in(['cash', 'bank', 'upi', 'card', 'other'])], 'reference' => ['required', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:5000']];
        }

        return [];
    }
}
