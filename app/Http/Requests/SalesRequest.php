<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! app(CompanyContext::class)->company || ! $this->user()) {
            return false;
        }$route = $this->route()->getName();
        $section = $this->route('section');
        $action = $this->route('action');
        $permission = match ($route) {
            'pos.quote','pos.cart.store','pos.cart.update' => 'pos.use','pos.checkout' => 'sales.post','pos.customer' => 'customers.create','sales.return' => 'returns.post',default => match ($section) {
                'customers' => $this->isMethod('put') ? 'customers.manage' : 'customers.create','registers' => 'registers.manage','sessions' => $action === 'close' ? 'registers.close' : ($action === 'cash' ? 'registers.cash' : 'registers.open'),'collections' => $action === 'reverse' ? 'collections.reverse' : ($action === 'allocate' ? 'collections.allocate' : 'collections.create'),'allocations' => 'collections.allocation.reverse','refunds' => 'refunds.post',default => null
            }
        };

        return $permission && $this->user()->can($permission);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $company = app(CompanyContext::class)->id();
        $money = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'];
        $quantity = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'];
        $optionalMoney = ['nullable', ...array_slice($money, 1)];
        $key = ['request_key' => ['required', 'uuid']];
        $reason = ['reason' => ['required', 'string', 'max:1000']];
        $exists = fn (string $table, bool $required = true) => [$required ? 'required' : 'nullable', 'integer', Rule::exists($table, 'id')->where('company_id', $company)];
        $route = $this->route()->getName();
        $section = $this->route('section');
        $action = $this->route('action');
        if (str_starts_with($route, 'pos.') && $route !== 'pos.customer') {
            return [...($route === 'pos.quote' ? [] : $key), 'location_id' => $exists('stock_locations'), 'customer_id' => $exists('customers', false), 'cart_id' => $exists('pos_carts', false), 'cart_version' => ['nullable', 'integer', 'min:1'], 'version' => [$this->isMethod('put') ? 'required' : 'nullable', 'integer', 'min:1'], 'name' => [str_contains($route, 'cart.') ? 'required' : 'nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:5000'], 'expected_total' => $optionalMoney, 'order_discount' => $optionalMoney, 'lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*' => ['array:product_id,quantity,unit_price,line_discount,serial_ids'], 'lines.*.product_id' => [...$exists('products'), 'distinct'], 'lines.*.quantity' => $quantity, 'lines.*.unit_price' => $optionalMoney, 'lines.*.line_discount' => $optionalMoney, 'lines.*.serial_ids' => ['sometimes', 'array', 'max:200'], 'lines.*.serial_ids.*' => ['integer'], 'payments' => ['sometimes', 'array', 'max:10'], 'payments.*' => ['array:method,amount,tendered,session_id,reference'], 'payments.*.method' => ['required', Rule::in(['cash', 'upi', 'card', 'bank', 'other'])], 'payments.*.amount' => $money, 'payments.*.tendered' => $optionalMoney, 'payments.*.session_id' => $exists('register_sessions', false), 'payments.*.reference' => ['nullable', 'string', 'max:100']];
        }
        if ($route === 'sales.return') {
            return [...$key, ...$reason, 'lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*' => ['array:sale_line_id,quantity,disposition,serial_ids'], 'lines.*.sale_line_id' => [...$exists('sales_lines'), 'distinct'], 'lines.*.quantity' => $quantity, 'lines.*.disposition' => ['required', Rule::in(['restock', 'no_restock'])], 'lines.*.serial_ids' => ['sometimes', 'array', 'max:200'], 'lines.*.serial_ids.*' => ['integer']];
        }
        if ($section === 'customers' || $route === 'pos.customer') {
            return ['code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/'], 'name' => ['required', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:1000'], 'is_active' => ['required', 'boolean'], 'opening_balance' => ['prohibited']];
        }
        if ($section === 'registers') {
            return ['branch_id' => $exists('branches'), 'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/'], 'name' => ['required', 'string', 'max:160'], 'is_active' => ['required', 'boolean']];
        }
        if ($section === 'sessions') {
            return match ($action) {
                'close' => ['closing_count' => $money, ...$reason],'cash' => [...$key, 'kind' => ['required', Rule::in(['in', 'out'])], 'amount' => $money, ...$reason],default => [...$key, 'register_id' => $exists('cash_registers'), 'cashier_id' => ['nullable', 'integer'], 'opening_float' => $money]
            };
        }
        if ($section === 'collections' && $action === 'reverse') {
            return $reason;
        }
        if ($section === 'collections' && $action === 'allocate') {
            return [...$key, 'sale_id' => $exists('sales_invoices'), 'amount' => $money];
        }
        if ($section === 'allocations') {
            return [...$key, 'amount' => $money, ...$reason];
        }
        if ($section === 'collections') {
            return [...$key, 'customer_id' => $exists('customers', false), 'sale_id' => $exists('sales_invoices', false), 'branch_id' => $exists('branches'), 'session_id' => $exists('register_sessions', false), 'amount' => $money, 'tendered' => $optionalMoney, 'allocation_amount' => $optionalMoney, 'method' => ['required', Rule::in(['cash', 'upi', 'card', 'bank', 'other'])], 'reference' => ['required', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:5000']];
        }
        if ($section === 'refunds') {
            return [...$key, ...$reason, 'return_id' => $exists('sales_returns', false), 'customer_id' => $exists('customers', false), 'branch_id' => $exists('branches'), 'session_id' => $exists('register_sessions', false), 'amount' => $money, 'method' => ['required', Rule::in(['cash', 'upi', 'card', 'bank', 'other'])], 'reference' => ['required', 'string', 'max:100']];
        }

        return [];
    }
}
