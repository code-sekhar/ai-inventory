<?php

namespace App;

use App\Models\CollectionAllocationReversal;
use App\Models\Customer;
use App\Models\CustomerAllocation;
use App\Models\CustomerCollection;
use App\Models\CustomerRefund;
use App\Models\RefundFunding;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\ServiceDeposit;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Support\Str;

class SalesFinanceService
{
    public function __construct(private SalesAccess $access, private RegisterService $registers) {}

    private function collectionCore(User $actor, array $data, ?SalesInvoice $sale, array $identity): CustomerCollection
    {
        $branchId = $sale?->branch_id ?? (int) $data['branch_id'];
        $this->access->allow($actor, 'collections.create', $branchId, true);
        $customerId = $sale ? $sale->customer_id : ($data['customer_id'] ?? null);
        if (! $customerId && ! $sale) {
            SalesAccess::fail('An independent collection needs a named customer.', 'customer_id');
        }if ($customerId) {
            $this->access->record(Customer::class, (int) $customerId);
        }$amount = InventoryDecimal::money($data['amount']);
        if (! InventoryDecimal::of($amount)->isPositive()) {
            SalesAccess::fail('Collection amount must be positive.', 'amount');
        }$tendered = InventoryDecimal::money($data['tendered'] ?? $amount);
        if (InventoryDecimal::of($tendered)->isLessThan($amount) || ($data['method'] !== 'cash' && ! InventoryDecimal::of($tendered)->isEqualTo($amount))) {
            SalesAccess::fail('Cash tendered must cover applied cash; electronic amounts must equal the recorded amount.', 'tendered');
        }$session = null;
        if ($data['method'] === 'cash') {
            $session = $this->registers->session($actor, (int) ($data['session_id'] ?? 0), $branchId);
        }
        $record = CustomerCollection::create([...$identity, 'branch_id' => $branchId, 'customer_id' => $customerId, 'sale_id' => $sale?->id, 'session_id' => $session?->id, 'currency' => $this->access->context->company->currency, 'method' => $data['method'], 'reference' => $data['reference'] ?? ('MAN-'.Str::ulid()), 'state' => 'posted', 'amount' => $amount, 'tendered' => $tendered, 'change_amount' => InventoryDecimal::money((string) InventoryDecimal::of($tendered)->minus($amount)), 'allocated_amount' => '0.00', 'unallocated_amount' => $amount, 'refunded_amount' => '0.00', 'reversed_amount' => '0.00', 'recorded_at' => now(), 'notes' => $data['notes'] ?? null, ...$this->access->actor($actor)]);
        if ($session) {
            $this->registers->entry($actor, $session, 'receipt', $amount, 'Manually recorded customer cash', $record->id);
        }$this->access->audit($actor, 'collection.posted', $record);

        return $record;
    }

    private function allocateCore(User $actor, CustomerCollection $collection, SalesInvoice $sale, string $amount, array $identity, bool $checkout = false): CustomerAllocation
    {
        $collection = $collection->fresh();
        $sale = $sale->fresh();
        $this->access->allow($actor, 'sales.view', $sale->branch_id);
        if ($collection->state !== 'posted' || ! in_array($sale->state, $checkout ? ['draft'] : ['posted'], true) || $collection->branch_id !== $sale->branch_id || $collection->customer_id !== $sale->customer_id || $collection->currency !== $sale->currency || (! $collection->customer_id && $collection->sale_id !== $sale->id)) {
            SalesAccess::fail('Allocate only matching posted invoice/customer/branch/currency records.');
        }if (! InventoryDecimal::of($amount)->isPositive() || InventoryDecimal::of($amount)->isGreaterThan((string) $collection->unallocated_amount) || InventoryDecimal::of($amount)->isGreaterThan((string) $sale->outstanding)) {
            SalesAccess::fail('Allocation exceeds collection credit or invoice outstanding.', 'amount');
        }
        $allocation = CustomerAllocation::create([...$identity, 'branch_id' => $sale->branch_id, 'collection_id' => $collection->id, 'sale_id' => $sale->id, 'amount' => InventoryDecimal::money($amount), 'reversed_amount' => '0.00', ...$this->access->actor($actor)]);
        $collection->update(['allocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->allocated_amount)->plus($amount)), 'unallocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->unallocated_amount)->minus($amount))]);
        $sale->update(['collected_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $sale->collected_amount)->plus($amount)), 'outstanding' => InventoryDecimal::money((string) InventoryDecimal::of((string) $sale->outstanding)->minus($amount))]);
        $this->access->audit($actor, 'allocation.created', $allocation);

        return $allocation;
    }

    private function identity(int $company): array
    {
        return ['company_id' => $company, 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', Str::uuid()->toString())];
    }

    public function checkoutPayments(User $actor, SalesInvoice $sale, array $payments): array
    {
        $result = [];
        foreach ($payments as $payment) {
            $collection = $this->collectionCore($actor, $payment, $sale, $this->identity($sale->company_id));
            $this->allocateCore($actor, $collection, $sale, $collection->amount, $this->identity($sale->company_id), true);
            $result[] = $collection->only(['method', 'amount', 'tendered', 'change_amount', 'reference']);
        }

        return $result;
    }

    public function collect(User $actor, array $data): CustomerCollection
    {
        return $this->access->change($actor, 'collections.create', function () use ($actor, $data) {
            $this->access->allow($actor, 'collections.view');

            return $this->access->memo(CustomerCollection::class, $actor, $data, function ($identity) use ($actor, $data) {
                $sale = ($data['sale_id'] ?? null) ? $this->access->record(SalesInvoice::class, (int) $data['sale_id']) : null;
                if ($sale) {
                    $this->access->allow($actor, 'sales.view', $sale->branch_id);
                    if (! $sale->customer_id || $sale->state !== 'posted') {
                        SalesAccess::fail('Later collections require a posted named-customer invoice.', 'sale_id');
                    }if (isset($data['customer_id']) && (int) $data['customer_id'] !== $sale->customer_id) {
                        SalesAccess::fail('Customer does not match the invoice.', 'customer_id');
                    }
                }$allocation = InventoryDecimal::money($data['allocation_amount'] ?? '0');
                if (InventoryDecimal::of($allocation)->isNegative() || InventoryDecimal::of($allocation)->isGreaterThan($data['amount']) || (! $sale && ! InventoryDecimal::of($allocation)->isZero())) {
                    SalesAccess::fail('Choose a valid explicit invoice allocation.', 'allocation_amount');
                }$collection = $this->collectionCore($actor, $data, $sale, $identity);
                if (! InventoryDecimal::of($allocation)->isZero()) {
                    $this->access->allow($actor, 'collections.allocate');
                    $this->allocateCore($actor, $collection, $sale, $allocation, $this->identity($collection->company_id));
                }

                return $collection->fresh();
            });
        });
    }

    public function allocate(User $actor, int $id, array $data): CustomerAllocation
    {
        return $this->access->change($actor, 'collections.allocate', function () use ($actor, $id, $data) {
            $collection = $this->access->record(CustomerCollection::class, $id);
            $this->access->allow($actor, 'collections.view', $collection->branch_id);

            return $this->access->memo(CustomerAllocation::class, $actor, ['collection_id' => $id, ...$data], fn ($identity) => $this->allocateCore($actor, $collection, $this->access->record(SalesInvoice::class, (int) $data['sale_id']), InventoryDecimal::money($data['amount']), $identity));
        });
    }

    public function applyServiceDeposit(User $actor, ServiceDeposit $deposit, SalesInvoice $sale, string $amount): void
    {
        app(ServiceAccess::class)->job($actor, $deposit->job_id, 'service.invoice', true);
        if ($sale->service_job_id !== $deposit->job_id || ! InventoryDecimal::of($amount)->isPositive() || InventoryDecimal::of($amount)->isGreaterThan((string) $deposit->remaining)) {
            SalesAccess::fail('Deposit allocation does not match this job/invoice.');
        }
        $collection = $this->access->record(CustomerCollection::class, $deposit->collection_id);
        if (InventoryDecimal::of($amount)->isGreaterThan((string) $collection->earmarked_amount)) {
            SalesAccess::fail('Earmarked collection balance does not reconcile.');
        }
        $collection->update(['earmarked_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->earmarked_amount)->minus($amount)), 'unallocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->unallocated_amount)->plus($amount))]);
        $this->allocateCore($actor, $collection, $sale, $amount, [...$this->identity($sale->company_id), 'service_deposit_id' => $deposit->id], true);
        $deposit->update(['remaining' => InventoryDecimal::money((string) InventoryDecimal::of((string) $deposit->remaining)->minus($amount)), 'allocated' => InventoryDecimal::money((string) InventoryDecimal::of((string) $deposit->allocated)->plus($amount))]);
    }

    private function release(User $actor, CustomerAllocation $allocation, string $amount, string $reason, array $identity, ?int $returnId = null): CollectionAllocationReversal
    {
        $sale = $this->access->record(SalesInvoice::class, $allocation->sale_id);
        $collection = $this->access->record(CustomerCollection::class, $allocation->collection_id);
        $remaining = InventoryDecimal::of((string) $allocation->amount)->minus((string) $allocation->reversed_amount);
        if (! InventoryDecimal::of($amount)->isPositive() || InventoryDecimal::of($amount)->isGreaterThan($remaining)) {
            SalesAccess::fail('Reversal exceeds the active allocation.', 'amount');
        }
        $event = CollectionAllocationReversal::create([...$identity, 'branch_id' => $sale->branch_id, 'allocation_id' => $allocation->id, 'return_id' => $returnId, 'amount' => InventoryDecimal::money($amount), 'reason' => $reason, ...$this->access->actor($actor)]);
        $allocation->update(['reversed_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $allocation->reversed_amount)->plus($amount))]);
        $collection->update(['allocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->allocated_amount)->minus($amount)), 'unallocated_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->unallocated_amount)->plus($amount))]);
        $sale->update(['collected_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $sale->collected_amount)->minus($amount)), 'outstanding' => InventoryDecimal::money((string) InventoryDecimal::of((string) $sale->outstanding)->plus($amount))]);
        $this->access->audit($actor, 'allocation.reversed', $event, $reason);

        return $event;
    }

    public function reverseAllocation(User $actor, int $id, array $data): CollectionAllocationReversal
    {
        return $this->access->change($actor, 'collections.allocation.reverse', function () use ($actor, $id, $data) {
            $allocation = $this->access->record(CustomerAllocation::class, $id);
            $this->access->allow($actor, 'collections.view', $allocation->branch_id);
            $linkedSale = $this->access->record(SalesInvoice::class, $allocation->sale_id);
            if ($allocation->service_deposit_id || ($linkedSale->service_job_id && in_array(ServiceJob::findOrFail($linkedSale->service_job_id)->status, ['Delivered', 'Cancelled'], true))) {
                SalesAccess::fail('Service deposit or terminal-job allocations require a service-aware correction.');
            }
            $this->access->allow($actor, 'collections.view', $allocation->branch_id);

            return $this->access->memo(CollectionAllocationReversal::class, $actor, ['allocation_id' => $id, ...$data], fn ($identity) => $this->release($actor, $allocation, $data['amount'], $data['reason'], $identity));
        });
    }

    public function applyReturnCredit(User $actor, SalesReturn $return): void
    {
        $sale = $this->access->record(SalesInvoice::class, $return->sale_id);
        $applied = InventoryDecimal::of($return->total)->isLessThan((string) $sale->outstanding) ? $return->total : (string) $sale->outstanding;
        $excess = InventoryDecimal::money((string) InventoryDecimal::of($return->total)->minus($applied));
        $remaining = InventoryDecimal::of($excess);
        foreach (CustomerAllocation::where('company_id', $sale->company_id)->where('sale_id', $sale->id)->orderByDesc('id')->cursor() as $allocation) {
            if ($remaining->isZero()) {
                break;
            }$available = InventoryDecimal::of((string) $allocation->amount)->minus((string) $allocation->reversed_amount);
            if (! $available->isPositive()) {
                continue;
            }$amount = $remaining->isLessThan($available) ? $remaining : $available;
            $this->release($actor, $allocation, (string) $amount, 'Return credit releases paid funds', $this->identity($sale->company_id), $return->id);
            $remaining = $remaining->minus($amount);
        }if (! $remaining->isZero()) {
            SalesAccess::fail('Invoice allocation history does not reconcile.');
        }$sale = $sale->fresh();
        $sale->update(['credited_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $sale->credited_amount)->plus($return->total)), 'outstanding' => InventoryDecimal::money((string) InventoryDecimal::of((string) $sale->outstanding)->minus($return->total))]);
        $return->update(['receivable_applied' => InventoryDecimal::money($applied), 'refundable_amount' => $excess]);
    }

    public function reverseCollection(User $actor, int $id, string $reason): CustomerCollection
    {
        return $this->access->change($actor, 'collections.reverse', function () use ($actor, $id, $reason) {
            $record = $this->access->record(CustomerCollection::class, $id);
            $this->access->allow($actor, 'collections.view', $record->branch_id);
            if ($record->state === 'reversed') {
                return $record;
            }if (! InventoryDecimal::of((string) ($record->earmarked_amount ?? '0'))->isZero() || ! InventoryDecimal::of((string) $record->allocated_amount)->isZero() || ! InventoryDecimal::of((string) $record->refunded_amount)->isZero()) {
                SalesAccess::fail('Release job earmarks and reverse all allocations first; refunded collections cannot be reversed.');
            }if ($record->method === 'cash') {
                $session = $this->registers->session($actor, $record->session_id, $record->branch_id);
                $this->registers->entry($actor, $session, 'collection_reverse', (string) InventoryDecimal::of((string) $record->amount)->negated(), $reason, $record->id);
            }$record->update(['state' => 'reversed', 'unallocated_amount' => '0.00', 'reversed_amount' => $record->amount, 'reversed_at' => now(), 'reversal_reason' => $reason]);
            $this->access->audit($actor, 'collection.reversed', $record, $reason);

            return $record;
        });
    }

    public function refund(User $actor, array $data): CustomerRefund
    {
        return $this->access->change($actor, 'refunds.post', function () use ($actor, $data) {
            $this->access->allow($actor, 'refunds.view');

            return $this->access->memo(CustomerRefund::class, $actor, $data, function ($identity) use ($actor, $data) {
                $return = ($data['return_id'] ?? null) ? $this->access->record(SalesReturn::class, (int) $data['return_id']) : null;
                $sale = $return ? $this->access->record(SalesInvoice::class, $return->sale_id) : null;
                $customerId = $return ? $return->customer_id : ($data['customer_id'] ?? null);
                $branchId = $return?->branch_id ?? (int) $data['branch_id'];
                $this->access->allow($actor, 'refunds.post', $branchId, true);
                if (! $return && ! $customerId) {
                    SalesAccess::fail('Choose a named customer or original sale return.', 'return_id');
                }if ($return && $return->state !== 'posted') {
                    SalesAccess::fail('Refunds require a posted return.');
                }if ($return && InventoryDecimal::of($data['amount'])->isGreaterThan(InventoryDecimal::of((string) $return->refundable_amount)->minus((string) $return->refunded_amount))) {
                    SalesAccess::fail('Refund exceeds this return’s remaining refundable credit.', 'amount');
                }
                $query = CustomerCollection::where('company_id', $this->access->context->id())->where('branch_id', $branchId)->where('state', 'posted')->where('currency', $this->access->context->company->currency);
                if ($customerId) {
                    $this->access->record(Customer::class, (int) $customerId);
                    $query->where('customer_id', $customerId);
                } else {
                    $query->whereNull('customer_id')->where('sale_id', $sale->id);
                }
                $credit = SalesAccess::total(clone $query, 'unallocated_amount');
                $outstanding = '0.00';
                if ($customerId) {
                    $outstanding = SalesAccess::total(SalesInvoice::where('company_id', $this->access->context->id())->where('branch_id', $branchId)->where('customer_id', $customerId)->where('state', 'posted'), 'outstanding');
                } $available = InventoryDecimal::of($credit)->minus($outstanding);
                $amount = InventoryDecimal::money($data['amount']);
                if (! InventoryDecimal::of($amount)->isPositive() || InventoryDecimal::of($amount)->isGreaterThan($available)) {
                    SalesAccess::fail('Refund exceeds real unallocated credit after outstanding invoices.', 'amount');
                }$session = $data['method'] === 'cash' ? $this->registers->session($actor, (int) ($data['session_id'] ?? 0), $branchId) : null;
                $refund = CustomerRefund::create([...$identity, 'branch_id' => $branchId, 'return_id' => $return?->id, 'customer_id' => $customerId, 'sale_id' => $sale?->id, 'session_id' => $session?->id, 'currency' => $this->access->context->company->currency, 'amount' => $amount, 'method' => $data['method'], 'reference' => $data['reference'], 'reason' => $data['reason'], ...$this->access->actor($actor)]);
                $remaining = InventoryDecimal::of($amount);
                foreach ($query->orderBy('id')->cursor() as $collection) {
                    if ($remaining->isZero()) {
                        break;
                    }$available = InventoryDecimal::of((string) $collection->unallocated_amount);
                    if (! $available->isPositive()) {
                        continue;
                    }$taken = $remaining->isLessThan($available) ? $remaining : $available;
                    RefundFunding::create(['company_id' => $refund->company_id, 'refund_id' => $refund->id, 'collection_id' => $collection->id, 'amount' => InventoryDecimal::money((string) $taken)]);
                    $collection->update(['unallocated_amount' => InventoryDecimal::money((string) $available->minus($taken)), 'refunded_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $collection->refunded_amount)->plus($taken))]);
                    $remaining = $remaining->minus($taken);
                }if (! $remaining->isZero()) {
                    SalesAccess::fail('Collection funding does not reconcile.');
                }if ($return) {
                    $return->update(['refunded_amount' => InventoryDecimal::money((string) InventoryDecimal::of((string) $return->refunded_amount)->plus($amount))]);
                }if ($session) {
                    $this->registers->entry($actor, $session, 'refund', (string) InventoryDecimal::of($amount)->negated(), $data['reason'], refundId: $refund->id);
                }$this->access->audit($actor, 'refund.posted', $refund, $data['reason']);

                return $refund;
            });
        });
    }
}
