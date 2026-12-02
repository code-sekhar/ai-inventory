<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceRequest extends FormRequest
{
    public static function permission(string $action): string
    {
        return match ($action) {
            'intake' => 'service.intake','assign' => 'service.assign','transition' => 'service.transition','diagnosis' => 'service.diagnose','note' => 'service.notes','estimate' => 'service.estimates','approval' => 'service.approval','reserve' => 'service.parts.reserve','release' => 'service.parts.release','consume' => 'service.parts.consume','part-return' => 'service.parts.return','install' => 'service.parts.install','deposit','deposit-release' => 'service.deposits','invoice' => 'service.invoice','qc' => 'service.qc','deliver' => 'service.deliver','cancel' => 'service.cancel','rework' => 'service.rework','photos' => 'service.photos',default => abort(404)
        };
    }

    public function authorize(): bool
    {
        return $this->user() && app(CompanyContext::class)->company && $this->user()->can(self::permission($this->route('action') ?? 'intake'));
    }

    public function rules(): array
    {
        $company = app(CompanyContext::class)->id();
        $exists = fn ($table, $required = true) => [$required ? 'required' : 'nullable', 'integer', Rule::exists($table, 'id')->where('company_id', $company)];
        $action = $this->route('action') ?? 'intake';
        $money = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'];
        $qty = ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'];
        $base = ['request_key' => ['required', 'uuid'], 'version' => [$action === 'intake' ? 'nullable' : 'required', 'integer', 'min:1'], 'reason' => [$action === 'intake' ? 'nullable' : 'required', 'string', 'max:2000'], 'device_password' => ['prohibited'], 'pin' => ['prohibited'], 'passcode' => ['prohibited']];

        return [...$base, ...match ($action) {
            'intake' => ['customer_id' => $exists('customers'), 'location_id' => $exists('stock_locations'), 'device_id' => $exists('customer_devices', false), 'device_type' => ['nullable', 'required_without:device_id', 'string', 'max:160'], 'brand' => ['nullable', 'required_without:device_id', 'string', 'max:160'], 'model' => ['nullable', 'required_without:device_id', 'string', 'max:160'], 'serial' => ['nullable', 'string', 'max:120'], 'complaint' => ['required', 'string', 'max:5000'], 'condition' => ['required', 'string', 'max:5000'], 'accessories' => ['required', 'string', 'max:2000'], 'customer_supplied_parts' => ['nullable', 'string', 'max:2000'], 'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'], 'acknowledgement' => ['required', 'string', 'max:200']],
            'assign' => ['technician_id' => ['required', 'integer']],
            'transition' => ['status' => ['required', Rule::in(['Diagnosing', 'Awaiting Approval', 'Awaiting Parts', 'In Progress', 'Quality Check', 'Ready for Collection'])]],
            'note','diagnosis' => ['visibility' => ['required', Rule::in(['internal', 'customer'])]],
            'estimate' => ['lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*' => ['array:product_id,kind,quantity,unit_price'], 'lines.*.product_id' => [...$exists('products'), 'distinct'], 'lines.*.kind' => ['required', Rule::in(['part', 'labour', 'service'])], 'lines.*.quantity' => $qty, 'lines.*.unit_price' => $money],
            'approval' => ['estimate_id' => $exists('service_estimates'), 'approved' => ['required', 'boolean'], 'channel' => ['required', Rule::in(['staff_recorded_in_person', 'staff_recorded_phone', 'staff_recorded_written'])], 'customer_name' => ['required', 'string', 'max:200']],
            'reserve' => ['product_id' => $exists('products'), 'quantity' => $qty, 'serial_ids' => ['sometimes', 'array', 'max:200'], 'serial_ids.*' => ['integer', 'distinct']],
            'release' => ['reservation_id' => $exists('service_reservations')],
            'consume' => ['reservation_id' => $exists('service_reservations'), 'quantity' => $qty, 'installed' => ['sometimes', 'boolean']],
            'install' => ['consumption_id' => $exists('service_consumptions')],
            'part-return' => ['consumption_id' => $exists('service_consumptions'), 'quantity' => $qty, 'serial_ids' => ['sometimes', 'array', 'max:200'], 'serial_ids.*' => ['integer', 'distinct']],
            'deposit' => ['collection_id' => $exists('customer_collections', false), 'amount' => $money, 'method' => ['required_without:collection_id', Rule::in(['cash', 'upi', 'card', 'bank', 'other'])], 'session_id' => [...$exists('register_sessions', false), Rule::requiredIf(! $this->filled('collection_id') && $this->input('method') === 'cash')], 'tendered' => ['nullable', ...array_slice($money, 1)], 'reference' => ['nullable', 'required_without:collection_id', 'string', 'max:100']],
            'deposit-release' => ['deposit_id' => $exists('service_deposits')],
            'invoice','cancel' => [],
            'qc' => ['checklist' => ['required', 'array:functional,safety,accessories,cleanliness'], 'checklist.functional' => ['required', 'boolean'], 'checklist.safety' => ['required', 'boolean'], 'checklist.accessories' => ['required', 'boolean'], 'checklist.cleanliness' => ['required', 'boolean']],
            'deliver' => ['accessory_checklist' => ['required', 'string', 'max:2000'], 'acknowledgement' => ['required', 'string', 'max:200'], 'credit_reason' => ['nullable', 'string', 'max:2000'], 'warranty_days' => ['required', 'integer', 'min:0', 'max:1825'], 'warranty_terms' => ['nullable', 'string', 'max:5000']],
            'rework' => ['accessories' => ['required', 'string', 'max:2000'], 'acknowledgement' => ['required', 'string', 'max:200']],
            'photos' => ['photos' => ['required', 'array', 'min:1', 'max:8'], 'photos.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000']],
        }];
    }
}
