<?php

namespace App;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\ServiceConsumption;
use App\Models\ServiceDeposit;
use App\Models\ServiceJob;
use App\Models\ServicePartReturn;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Support\Str;

class ServiceFinance
{
    public function __construct(private ServiceAccess $scope, private SalesFinanceService $finance, private SalesService $sales) {}

    public function action(User $actor, int $id, string $action, array $data): ServiceJob
    {
        return $this->scope->change($actor, $id, $action === 'invoice' ? 'service.invoice' : 'service.deposits', $action, $data, function (ServiceJob $job) use ($actor, $action, $data) {
            $this->scope->mutable($job);
            $this->scope->access->allow($actor, 'service.finance.view', $job->branch_id);
            if ($action === 'invoice') {
                $this->invoice($actor, $job);

                return;
            }
            if ($action === 'deposit-release') {
                $deposit = ServiceDeposit::where('company_id', $job->company_id)->where('job_id', $job->id)->findOrFail($data['deposit_id']);
                $this->release($actor, $job, $deposit);

                return;
            }
            if ($job->invoice_id) {
                SalesAccess::fail('Use normal invoice collections for remaining amounts; new job earmarks are blocked after invoicing.');
            }
            $collection = ($data['collection_id'] ?? null) ? $this->scope->access->record(CustomerCollection::class, (int) $data['collection_id']) : $this->finance->collect($actor, ['request_key' => $data['request_key'], 'customer_id' => $job->customer_id, 'branch_id' => $job->branch_id, 'session_id' => $data['session_id'] ?? null, 'method' => $data['method'], 'amount' => $data['amount'], 'tendered' => $data['tendered'] ?? null, 'allocation_amount' => '0.00', 'reference' => $data['reference'], 'notes' => 'Service deposit for '.$job->reference]);
            if ($collection->customer_id !== $job->customer_id || $collection->branch_id !== $job->branch_id || $collection->currency !== $this->scope->access->context->company->currency || $collection->state !== 'posted') {
                SalesAccess::fail('Choose a posted collection of this customer, branch and currency.', 'collection_id');
            }$amount = InventoryDecimal::money($data['amount']);
            if (! InventoryDecimal::of($amount)->isPositive() || InventoryDecimal::of($amount)->isGreaterThan((string) $collection->unallocated_amount)) {
                SalesAccess::fail('Deposit exceeds unallocated collection credit.', 'amount');
            }ServiceDeposit::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'collection_id' => $collection->id, 'amount' => $amount, 'remaining' => $amount, 'allocated' => '0.00', 'released' => '0.00', ...$this->scope->access->actor($actor)]);
            $collection->update(['earmarked_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->earmarked_amount)->plus($amount)), 'unallocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->unallocated_amount)->minus($amount))]);
        });
    }

    private function release(User $actor, ServiceJob $job, ServiceDeposit $deposit): void
    {
        if (! InventoryDecimal::of((string) $deposit->remaining)->isPositive()) {
            SalesAccess::fail('This earmark has no remaining credit to release.');
        }$collection = $this->scope->access->record(CustomerCollection::class, $deposit->collection_id);
        $amount = (string) $deposit->remaining;
        $collection->update(['earmarked_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->earmarked_amount)->minus($amount)), 'unallocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->unallocated_amount)->plus($amount))]);
        $deposit->update(['remaining' => '0.00', 'released' => InventoryDecimal::money((string) InventoryDecimal::of((string) $deposit->released)->plus($amount))]);
        $this->scope->event($actor, $job, 'deposit_released', 'Job credit released, not automatically refunded', ['deposit_id' => $deposit->id]);
    }

    public function releaseAll(User $actor, ServiceJob $job): void
    {
        foreach (ServiceDeposit::where('job_id', $job->id)->get() as $d) {
            if (InventoryDecimal::of((string) $d->remaining)->isPositive()) {
                $this->release($actor, $job, $d);
            }
        }
    }

    private function invoice(User $actor, ServiceJob $job): void
    {
        if ($job->invoice_id) {
            SalesAccess::fail('This job already has its immutable final invoice.');
        }if (! in_array($job->status, ['Quality Check', 'Ready for Collection'], true) || ! ($job->qc['passed'] ?? false)) {
            SalesAccess::fail('A passing quality check is required before final invoicing.');
        }$estimate = $this->scope->approved($job);
        $lines = [];
        $position = 0;
        foreach ($estimate->lines as $approved) {
            $product = $this->scope->access->record(Product::class, (int) $approved['product_id']);
            if (! $product->is_active || $product->type !== $approved['product_type'] || $product->unit_id !== (int) $approved['unit_id']) {
                SalesAccess::fail('Approved product tracking changed or is inactive. Reapprove the correct scope before invoicing.');
            }$quantity = $approved['quantity'];
            $issue = '0.00000000';
            $serials = [];
            $sources = [];
            if ($approved['kind'] === 'part') {
                $rows = ServiceConsumption::where('job_id', $job->id)->where('product_id', $product->id)->get();
                $quantity = InventoryDecimal::quantity((string) InventoryDecimal::of(SalesAccess::sum($rows->pluck('quantity'), 6))->minus(SalesAccess::sum($rows->pluck('returned_quantity'), 6)));
                if (InventoryDecimal::of($quantity)->isZero()) {
                    continue;
                }if (InventoryDecimal::of($quantity)->isGreaterThan($approved['quantity'])) {
                    SalesAccess::fail('Consumed parts exceed the approved scope.');
                }$issue = InventoryDecimal::value((string) InventoryDecimal::of(SalesAccess::sum($rows->pluck('value'), 8))->minus(SalesAccess::sum($rows->pluck('returned_value'), 8)));
                foreach ($rows as $c) {
                    if (InventoryDecimal::of((string) $c->quantity)->isGreaterThan((string) $c->returned_quantity)) {
                        $sources[] = $c->id;
                    }$returned = ServicePartReturn::where('consumption_id', $c->id)->get()->flatMap(fn ($r) => array_column($r->serials, 'id'))->all();
                    foreach ($c->serials as $s) {
                        if (! in_array($s['id'], $returned, true)) {
                            $serials[] = $s;
                        }
                    }
                }
            }
            $net = InventoryDecimal::money((string) InventoryDecimal::of($quantity)->multipliedBy($approved['unit_price']));
            $lines[] = ['company_id' => $job->company_id, 'product_id' => $product->id, 'position' => ++$position, 'name' => $approved['name'], 'sku' => $approved['sku'], 'product_type' => $approved['product_type'], 'unit_id' => $approved['unit_id'], 'unit_code' => $approved['unit_code'], 'quantity_precision' => $approved['quantity_precision'], 'quantity' => $quantity, 'unit_price' => $approved['unit_price'], 'gross' => $net, 'line_discount' => '0.00', 'order_discount' => '0.00', 'net' => $net, 'returned_quantity' => '0.000000', 'returned_credit' => '0.00', 'restocked_quantity' => '0.000000', 'restocked_value' => '0.00000000', 'issue_value' => $issue, 'serials' => $serials, 'service_consumption_ids' => $sources];
        }
        if (! $lines) {
            SalesAccess::fail('No approved billable work or net consumed parts remain.');
        }$total = SalesAccess::sum(array_column($lines, 'net'));
        if (InventoryDecimal::of($total)->isGreaterThan((string) $estimate->total)) {
            SalesAccess::fail('Final charges exceed the approved estimate.');
        }$company = $this->scope->access->context->company;
        $customer = $this->scope->access->record(Customer::class, $job->customer_id);
        $branch = Branch::findOrFail($job->branch_id);
        $location = StockLocation::findOrFail($job->location_id);
        $invoice = SalesInvoice::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'location_id' => $job->location_id, 'customer_id' => $job->customer_id, 'service_job_id' => $job->id, 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', 'job:'.$job->id.':'.$estimate->id), 'reference' => 'SAL-'.Str::upper((string) Str::ulid()), 'currency' => $company->currency, 'state' => 'draft', 'company_snapshot' => $company->only(['name', 'email', 'phone', 'address', 'currency']), 'branch_snapshot' => $branch->only(['name', 'code', 'address', 'phone']), 'customer_snapshot' => $customer->only(['code', 'name', 'phone', 'email', 'address']), 'location_name' => $location->name, 'notes' => 'Final service invoice for '.$job->reference.'; parts issued through job consumption.', 'gross' => $total, 'line_discount' => '0.00', 'order_discount' => '0.00', 'total' => $total, 'collected_amount' => '0.00', 'credited_amount' => '0.00', 'outstanding' => $total, ...$this->scope->access->actor($actor)]);
        foreach ($lines as $l) {
            $invoice->lines()->create($l);
        }$payments = [];
        foreach (ServiceDeposit::where('job_id', $job->id)->orderBy('id')->get() as $d) {
            $invoice = $invoice->fresh();
            if (InventoryDecimal::of((string) $invoice->outstanding)->isZero()) {
                break;
            }$amount = InventoryDecimal::of((string) $d->remaining)->isLessThan((string) $invoice->outstanding) ? (string) $d->remaining : (string) $invoice->outstanding;
            if (! InventoryDecimal::of($amount)->isPositive()) {
                continue;
            }$this->finance->applyServiceDeposit($actor, $d, $invoice, $amount);
            $collection = $this->scope->access->record(CustomerCollection::class, $d->collection_id);
            $payments[] = ['method' => 'deposit '.$collection->method, 'amount' => $amount, 'tendered' => $amount, 'change_amount' => '0.00', 'reference' => 'Earmarked collection '.$collection->reference];
        }
        $invoice = $this->sales->finalizeSnapshot($actor,$invoice->fresh(),$payments);
        $job->invoice_id = $invoice->id;
        $job->save();
    }
}
