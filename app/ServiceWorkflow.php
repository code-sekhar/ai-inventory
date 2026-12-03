<?php

namespace App;

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Membership;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\ServiceApproval;
use App\Models\ServiceConsumption;
use App\Models\ServiceDeposit;
use App\Models\ServiceEstimate;
use App\Models\ServiceEvent;
use App\Models\ServiceJob;
use App\Models\ServicePhoto;
use App\Models\ServiceReservation;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ServiceWorkflow
{
    public function __construct(private ServiceAccess $scope, private InventoryService $stock) {}

    public function intake(User $actor, array $data): ServiceJob
    {
        return $this->scope->access->change($actor, 'service.intake', function () use ($actor, $data) {
            $company = $this->scope->access->context->company;
            $key = mb_strtolower($data['request_key']);
            $hash = hash('sha256', json_encode([$data, $actor->id], JSON_THROW_ON_ERROR));
            $old = ServiceEvent::where('company_id', $company->id)->where('request_key', $key)->first();
            if ($old) {
                if ($old->action !== 'intake' || $old->payload_hash !== $hash) {
                    SalesAccess::fail('Request key belongs to different input.', 'request_key');
                }

                return $this->scope->job($actor, $old->job_id, 'service.intake');
            }
            $location = $this->stock->location($actor, (int) $data['location_id'], true);
            $this->scope->access->allow($actor, 'service.intake', $location->branch_id, true);
            $customer = $this->scope->access->record(Customer::class, (int) $data['customer_id']);
            if (! $customer->is_active) {
                SalesAccess::fail('Choose an active named customer.', 'customer_id');
            }$device = ($data['device_id'] ?? null) ? $this->scope->access->record(CustomerDevice::class, (int) $data['device_id']) : CustomerDevice::create(['company_id' => $company->id, 'customer_id' => $customer->id, ...collect($data)->only(['device_type', 'brand', 'model', 'serial'])->all()]);
            if ($device->customer_id !== $customer->id) {
                SalesAccess::fail('This device belongs to another customer.', 'device_id');
            }
            $job = ServiceJob::create(['company_id' => $company->id, 'branch_id' => $location->branch_id, 'location_id' => $location->id, 'customer_id' => $customer->id, 'device_id' => $device->id, 'reference' => 'JOB-'.Str::upper((string) Str::ulid()), 'version' => 1, 'status' => 'Received', 'intake_snapshot' => ['company' => $company->only(['name', 'phone', 'address']), 'branch' => $location->branch->only(['name', 'address']), 'customer' => $customer->only(['name', 'code', 'phone', 'email', 'address']), 'device' => $device->only(['device_type', 'brand', 'model', 'serial']), 'date' => now()->toIso8601String(), 'staff' => $actor->name, 'acknowledgement' => $data['acknowledgement'], 'acknowledgement_channel' => 'staff_recorded', 'complaint' => $data['complaint'], 'condition' => $data['condition'], 'accessories' => $data['accessories'], 'customer_supplied_parts' => $data['customer_supplied_parts'] ?? null, 'expected_date' => $data['expected_date'] ?? null], ...collect($data)->only(['complaint', 'condition', 'accessories', 'customer_supplied_parts', 'acknowledgement', 'expected_date'])->all(), ...$this->scope->access->actor($actor)]);
            $this->scope->event($actor, $job, 'intake', 'Device received; acknowledgement recorded by staff', ['status' => 'Received'], $key, $hash);

            return $job;
        });
    }

    public function action(User $actor, int $id, string $action, array $data): ServiceJob
    {
        $permission = match ($action) {
            'assign' => 'service.assign','transition' => 'service.transition','diagnosis' => 'service.diagnose','note' => 'service.notes','estimate' => 'service.estimates','approval' => 'service.approval','qc' => 'service.qc','deliver' => 'service.deliver','cancel' => 'service.cancel','rework' => 'service.rework',default => abort(404)
        };

        return $this->scope->change($actor, $id, $permission, $action, $data, function (ServiceJob $job) use ($actor, $action, $data) {
            if ($action !== 'rework') {
                $this->scope->mutable($job);
            }if ($job->invoice_id && in_array($action, ['assign', 'estimate', 'approval', 'cancel'], true)) {
                SalesAccess::fail('The final invoice is immutable. A service-aware correction is required.');
            }
            switch ($action) {
                case 'assign':$member = Membership::where('company_id', $job->company_id)->where('user_id', (int) $data['technician_id'])->firstOrFail();
                    $tech = User::findOrFail($member->user_id);
                    if (! $tech->can('service.diagnose') || (! $tech->hasRole('Owner') && ! $member->branches()->whereKey($job->branch_id)->exists())) {
                        SalesAccess::fail('Choose an eligible technician with this company/branch access.', 'technician_id');
                    }$job->technician_id = $tech->id;
                    $job->technician_name = $tech->name;
                    break;
                case 'transition':$next = $data['status'];
                    $graph = ['Received' => ['Diagnosing'], 'Diagnosing' => ['Awaiting Approval', 'Awaiting Parts', 'In Progress'], 'Awaiting Approval' => ['Diagnosing', 'Awaiting Parts', 'In Progress'], 'Awaiting Parts' => ['Diagnosing', 'Awaiting Approval', 'In Progress'], 'In Progress' => ['Awaiting Parts', 'Awaiting Approval', 'Quality Check'], 'Quality Check' => ['In Progress', 'Ready for Collection'], 'Ready for Collection' => ['Quality Check']];
                    if (! in_array($next, $graph[$job->status] ?? [], true)) {
                        SalesAccess::fail('Invalid status transition.', 'status');
                    }if ($next === 'In Progress') {
                        if (! $job->technician_id) {
                            SalesAccess::fail('Assign a technician first.');
                        }$this->scope->approved($job);
                    }if ($next === 'Ready for Collection' && ! ($job->qc['passed'] ?? false)) {
                        SalesAccess::fail('Record a passing quality check first.');
                    }$job->status = $next;
                    if ($next === 'In Progress') {
                        $job->qc = null;
                    }break;
                case 'diagnosis':case 'note':break;
                case 'estimate':$this->estimate($actor, $job, $data);
                    break;
                case 'approval':$estimate = ServiceEstimate::where('job_id', $job->id)->findOrFail($data['estimate_id']);
                    if ($job->estimate_id !== $estimate->id || ServiceApproval::where('estimate_id', $estimate->id)->exists()) {
                        SalesAccess::fail('Approve or reject the current undecided estimate only.');
                    }ServiceApproval::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'estimate_id' => $estimate->id, 'approved' => $data['approved'], 'channel' => $data['channel'], 'customer_name' => $data['customer_name'], 'note' => $data['reason'], 'recorded_at' => now(), ...$this->scope->access->actor($actor)]);
                    $job->status = $data['approved'] ? (collect($estimate->lines)->contains('kind', 'part') ? 'Awaiting Parts' : 'In Progress') : 'Diagnosing';
                    $job->qc = null;
                    break;
                case 'qc':if ($job->status !== 'Quality Check') {
                    SalesAccess::fail('Move the job to Quality Check first.');
                }$passed = ! in_array(false, array_values($data['checklist']), true);
                    $job->qc = ['passed' => $passed, 'checklist' => $data['checklist'], 'reason' => $data['reason'], 'actor' => $actor->name, 'recorded_at' => now()->toIso8601String()];
                    break;
                case 'deliver':if ($job->status !== 'Ready for Collection' || ! ($job->qc['passed'] ?? false) || ! $job->invoice_id) {
                    SalesAccess::fail('Ready status, passing QC and a final invoice are required.');
                }$invoice = SalesInvoice::where('company_id', $job->company_id)->findOrFail($job->invoice_id);
                    if ($invoice->state !== 'posted') {
                        SalesAccess::fail('The final invoice must be posted.');
                    }if (InventoryDecimal::of((string) $invoice->outstanding)->isPositive()) {
                        $this->scope->access->allow($actor, 'service.deliver_credit', $job->branch_id);
                        if (trim($data['credit_reason'] ?? '') === '') {
                            SalesAccess::fail('Record a reason for delivery with unpaid credit.', 'credit_reason');
                        }
                    }if (ServiceReservation::where('job_id', $job->id)->where('state', 'active')->exists() || ServiceDeposit::where('job_id', $job->id)->get()->contains(fn ($d) => InventoryDecimal::of((string) $d->remaining)->isPositive())) {
                        SalesAccess::fail('Release unused reservations and settle/release remaining earmarks before delivery.');
                    }$job->status = 'Delivered';
                    $job->delivered_at = now();
                    $job->delivery = ['accessories' => $data['accessory_checklist'], 'acknowledged_by' => $data['acknowledgement'], 'channel' => 'staff_recorded', 'actor' => $actor->name, 'credit_reason' => $data['credit_reason'] ?? null, 'reason' => $data['reason'], 'date' => now()->toIso8601String()];
                    $job->warranty_start = now($this->scope->access->context->company->timezone)->toDateString();
                    $job->warranty_days = $data['warranty_days'];
                    $job->warranty_terms = $data['warranty_terms'] ?? null;
                    break;
                case 'cancel':if (ServiceConsumption::where('job_id', $job->id)->get()->contains(fn ($c) => InventoryDecimal::of((string) $c->quantity)->isGreaterThan((string) $c->returned_quantity))) {
                    SalesAccess::fail('Settle consumed parts first. Return only unused/uninstalled parts; installed parts require final invoicing instead of cancellation.');
                }app(ServiceParts::class)->releaseAll($actor, $job);
                    app(ServiceFinance::class)->releaseAll($actor, $job);
                    $job->status = 'Cancelled';
                    break;
                case 'rework':if (! in_array($job->status, ['Delivered', 'Cancelled'], true)) {
                    SalesAccess::fail('Rework requires a delivered or cancelled original.');
                }$child = $this->intake($actor, ['request_key' => Str::uuid()->toString(), 'location_id' => $job->location_id, 'customer_id' => $job->customer_id, 'device_id' => $job->device_id, 'complaint' => $data['reason'], 'condition' => $job->condition, 'accessories' => $data['accessories'], 'acknowledgement' => $data['acknowledgement']]);
                    $child->update(['parent_id' => $job->id]);
                    $this->scope->event($actor, $child, 'rework_link', 'Linked rework; no automatic free parts or charges', ['parent_id' => $job->id]);
                    break;
            }$job->save();
        });
    }

    private function estimate(User $actor, ServiceJob $job, array $data): void
    {
        $lines = [];
        $seen = [];
        foreach ($data['lines'] as $input) {
            $product = $this->scope->access->record(Product::class, (int) $input['product_id']);
            $product->load('unit');
            if (! $product->is_active || in_array($product->id, $seen, true)) {
                SalesAccess::fail('Choose distinct active catalog products/services.', 'lines');
            }$seen[] = $product->id;
            $kind = $input['kind'];
            if (($kind === 'part') !== ($product->type !== 'service')) {
                SalesAccess::fail('Parts require stock/serial products; labour/service charges require catalog services.', 'lines');
            }$qty = InventoryDecimal::quantity($input['quantity']);
            try {
                InventoryDecimal::of($qty)->toScale($product->type === 'serial' ? 0 : $product->unit->quantity_precision);
            } catch (RoundingNecessaryException) {
                SalesAccess::fail('Quantity exceeds product precision.', 'lines');
            }if (! InventoryDecimal::of($qty)->isPositive()) {
                SalesAccess::fail('Quantities must be positive.', 'lines');
            }$price = InventoryDecimal::money($input['unit_price']);
            $lines[] = ['product_id' => $product->id, 'kind' => $kind, 'name' => $product->name, 'sku' => $product->sku, 'product_type' => $product->type, 'unit_id' => $product->unit_id, 'unit_code' => $product->unit->code, 'quantity_precision' => $product->unit->quantity_precision, 'quantity' => $qty, 'unit_price' => $price, 'amount' => InventoryDecimal::money((string) InventoryDecimal::of($qty)->multipliedBy($price))];
        }
        foreach (ServiceConsumption::where('job_id', $job->id)->get()->groupBy('product_id') as $productId => $consumed) {
            $net = InventoryDecimal::of(SalesAccess::sum($consumed->pluck('quantity'), 6))->minus(SalesAccess::sum($consumed->pluck('returned_quantity'), 6));
            $line = collect($lines)->firstWhere('product_id', $productId);
            if ($net->isPositive() && (! $line || $line['kind'] !== 'part' || $net->isGreaterThan($line['quantity']))) {
                SalesAccess::fail('New estimates must cover already consumed net parts.', 'lines');
            }
        }
        $estimate = ServiceEstimate::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'version' => (ServiceEstimate::where('job_id', $job->id)->max('version') ?? 0) + 1, 'lines' => $lines, 'total' => SalesAccess::sum(array_column($lines, 'amount')), 'currency' => $this->scope->access->context->company->currency, ...$this->scope->access->actor($actor)]);
        $job->estimate_id = $estimate->id;
        $job->status = 'Awaiting Approval';
        $job->qc = null;
    }

    public function photos(User $actor, int $id, array $data): ServiceJob
    {
        $paths = [];
        try {
            $result = $this->scope->change($actor, $id, 'service.photos', 'photos', $data, function (ServiceJob $job) use ($actor, $data, &$paths) {
                $this->scope->mutable($job);
                if (ServicePhoto::where('job_id', $job->id)->count() + count($data['photos']) > 12) {
                    SalesAccess::fail('A job supports at most 12 intake photos.', 'photos');
                }foreach ($data['photos'] as $file) {
                    $path = $file->store('service/'.$job->company_id.'/'.$job->id, 'local');
                    if (! $path) {
                        SalesAccess::fail('Photo storage failed. Retry the upload.', 'photos');
                    }$paths[] = $path;
                    ServicePhoto::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'path' => $path, 'mime' => $file->getMimeType(), 'size' => $file->getSize(), ...$this->scope->access->actor($actor)]);
                }
            });
            Storage::disk('local')->delete(array_values(array_diff($paths, ServicePhoto::whereIn('path', $paths)->pluck('path')->all())));

            return $result;
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }
    }
}
