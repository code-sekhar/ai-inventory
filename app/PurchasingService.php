<?php

namespace App;

use App\Models\Branch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ReceiptPortion;
use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use App\Models\Supplier;
use App\Models\SupplierAllocation;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use App\Models\SupplierPayment;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PurchasingService
{
    public function __construct(private CompanyContext $context, private FoundationService $foundation, private InventoryService $inventory) {}

    public static function fail(string $message, string $field = 'action'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function access(User $actor, string $permission, ?int $branchId = null): void
    {
        $this->context->id();
        abort_unless($actor->can($permission), 403);
        if ($branchId !== null) {
            abort_unless($this->context->canAccessBranch($actor, $branchId), 403);
            if ($this->context->branch && $this->context->branch->id !== $branchId) {
                self::fail('Select this document branch, or all allowed branches, in the header.');
            }
        }
    }

    public function costs(User $actor): void
    {
        abort_unless($this->inventory->valuation($actor), 403);
    }

    public function record(string $class, int $id): Model
    {
        return $class::where('company_id', $this->context->id())->findOrFail($id);
    }

    private function audit(User $actor, string $event, Model $record, ?string $reason = null): void
    {
        $this->foundation->audit($actor, 'purchasing.'.$event, class_basename($record).' #'.$record->id, ['record_id' => $record->id, 'branch_id' => $record->branch_id, 'reason' => $reason]);
    }

    private function remember(string $class, array $data, Closure $create): Model
    {
        $key = mb_strtolower($data['request_key']);
        $canonical = $data;
        unset($canonical['request_key']);
        $hash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
        $old = $class::where('company_id', $this->context->id())->where('request_key', $key)->first();
        if ($old) {
            if ($old->payload_hash !== $hash) {
                self::fail('This request key was already used for different input.', 'request_key');
            }

            return $old;
        }

        return $create(['company_id' => $this->context->id(), 'request_key' => $key, 'payload_hash' => $hash]);
    }

    public function saveSupplier(User $actor, array $data, ?int $id): Supplier
    {
        return $this->foundation->change($actor, 'suppliers.manage', function () use ($actor, $data, $id) {
            $supplier = $id ? $this->record(Supplier::class, $id) : new Supplier(['company_id' => $this->context->id()]);
            if (Supplier::where('company_id', $this->context->id())->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                self::fail('This supplier code is already used.', 'code');
            }
            $supplier->fill($data)->save();
            $this->audit($actor, 'supplier.saved', $supplier);

            return $supplier;
        });
    }

    private function supplier(int $id, bool $active = false): Supplier
    {
        $supplier = Supplier::where('company_id', $this->context->id())->lockForUpdate()->findOrFail($id);
        if ($active && ! $supplier->is_active) {
            self::fail('Choose an active supplier.', 'supplier_id');
        }

        return $supplier;
    }

    private function lines(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $product = $this->record(Product::class, (int) $line['product_id']);
            $product->load('unit');
            if (! $product->is_active || $product->type === 'service') {
                self::fail('Choose active stock or serial products.', 'lines');
            }
            $quantity = InventoryDecimal::quantity($line['quantity']);
            try {
                InventoryDecimal::of($quantity)->toScale($product->type === 'serial' ? 0 : $product->unit->quantity_precision);
            } catch (RoundingNecessaryException) {
                self::fail('Quantity exceeds product unit precision.', 'lines');
            }
            if (! InventoryDecimal::of($quantity)->isPositive()) {
                self::fail('Ordered quantities must be positive.', 'lines');
            }
            $cost = InventoryDecimal::value($line['unit_cost']);
            $result[] = ['product_id' => $product->id, 'unit_id' => $product->unit_id, 'product_type' => $product->type, 'product_name' => $product->name, 'sku' => $product->sku, 'unit_code' => $product->unit->code, 'quantity' => $quantity, 'received_quantity' => '0.000000', 'unit_cost' => $cost, 'amount' => InventoryDecimal::money((string) InventoryDecimal::of($quantity)->multipliedBy($cost))];
        }

        return $result;
    }

    public static function sum(iterable $values): string
    {
        $sum = InventoryDecimal::of('0');
        foreach ($values as $value) {
            $sum = $sum->plus((string) $value);
        }

        return (string) $sum;
    }

    public function order(User $actor, array $data, ?int $id): PurchaseOrder
    {
        return $this->foundation->change($actor, $id ? 'purchases.update' : 'purchases.create', function () use ($actor, $data, $id) {
            abort_unless($actor->can('products.view_cost'), 403);
            $supplier = $this->supplier((int) $data['supplier_id'], true);
            $location = $this->inventory->location($actor, (int) $data['location_id'], true);
            $lines = $this->lines($data['lines']);
            $save = function (array $identity) use ($actor, $data, $id, $supplier, $location, $lines) {
                $order = $id ? $this->record(PurchaseOrder::class, $id) : new PurchaseOrder($identity);
                $this->access($actor, $id ? 'purchases.update' : 'purchases.create', $location->branch_id);
                if ($id) {
                    $this->access($actor, 'purchases.update', $order->branch_id);
                    if ($order->state !== 'draft') {
                        self::fail('Only draft purchase orders can be edited.');
                    }
                    if ($order->version !== (int) $data['version']) {
                        self::fail('This draft changed. Reload before editing.', 'version');
                    }
                    $order->lines()->delete();
                }
                if (PurchaseOrder::where('company_id', $this->context->id())->where('reference', $data['reference'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                    self::fail('This purchase reference is already used.', 'reference');
                }
                $order->fill(['supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'supplier_snapshot' => $supplier->only(['code', 'name', 'contact_person', 'phone', 'email', 'address', 'tax_identifier', 'payment_terms']), 'branch_id' => $location->branch_id, 'location_id' => $location->id, 'reference' => $data['reference'], 'currency' => $this->context->company->currency, 'order_date' => $data['order_date'], 'expected_date' => $data['expected_date'] ?? null, 'notes' => $data['notes'] ?? null, 'state' => 'draft', 'version' => $id ? $order->version + 1 : 1, 'total' => InventoryDecimal::money(self::sum(array_column($lines, 'amount'))), 'actor_id' => $actor->id, 'actor_name' => $actor->name])->save();
                foreach ($lines as $line) {
                    $order->lines()->create(['company_id' => $order->company_id, ...$line]);
                }
                $this->audit($actor, 'order.saved', $order);

                return $order;
            };

            return $id ? $save([]) : $this->remember(PurchaseOrder::class, $data, $save);
        });
    }

    public function orderAction(User $actor, int $id, string $action, ?string $reason): PurchaseOrder
    {
        return $this->foundation->change($actor, $action === 'confirm' ? 'purchases.confirm' : 'purchases.close', function () use ($actor, $id, $action, $reason) {
            $order = $this->record(PurchaseOrder::class, $id);
            $this->access($actor, $action === 'confirm' ? 'purchases.confirm' : 'purchases.close', $order->branch_id);
            if ($action === 'confirm') {
                abort_unless($actor->can('products.view_cost'), 403);
                if ($order->state === 'confirmed') {
                    return $order;
                }
                if ($order->state !== 'draft') {
                    self::fail('Only draft orders can be confirmed.');
                }
                $this->supplier($order->supplier_id, true);
                $this->inventory->location($actor, $order->location_id, true);
                foreach ($order->lines as $line) {
                    $p = $this->record(Product::class, $line->product_id);
                    if (! $p->is_active || $p->type !== $line->product_type || $p->unit_id !== $line->unit_id) {
                        self::fail('A product changed. Update the draft before confirmation.');
                    }
                }
                $this->lines($order->lines->map->only(['product_id', 'quantity', 'unit_cost'])->all());
                $order->update(['state' => 'confirmed', 'confirmed_at' => now()]);
            } else {
                if ($order->state === $action.'d' || ($action === 'close' && $order->state === 'closed') || ($action === 'cancel' && $order->state === 'cancelled')) {
                    return $order;
                }
                if (! in_array($order->state, ['draft', 'confirmed'], true) || ($action === 'close' && $order->state !== 'confirmed')) {
                    self::fail('This order cannot make that transition.');
                }
                if ($action === 'cancel' && $order->lines->contains(fn ($l) => ! InventoryDecimal::of((string) $l->received_quantity)->isZero())) {
                    self::fail('Received orders cannot be cancelled. Close their outstanding quantities instead.');
                }
                $order->update(['state' => $action === 'cancel' ? 'cancelled' : 'closed', 'closed_at' => now(), 'close_reason' => $reason]);
            }
            $this->audit($actor, 'order.'.$action, $order, $reason);

            return $order;
        });
    }

    public function receipt(User $actor, int $id, array $data): StockDocument
    {
        return $this->foundation->change($actor, 'receipts.create', function () use ($actor, $id, $data) {
            $this->costs($actor);
            $order = $this->record(PurchaseOrder::class, $id);
            $this->access($actor, 'receipts.create', $order->branch_id);
            if ($order->state !== 'confirmed') {
                self::fail('Receipts require a confirmed open order.');
            }
            $input = ['kind' => 'purchase', 'purchase_order_id' => $id, 'location_id' => $order->location_id, 'effective_date' => $data['effective_date'], 'reason' => $data['reason'], 'request_key' => $data['request_key'], 'lines' => []];
            foreach ($data['lines'] as $line) {
                $orderLine = $order->lines()->findOrFail($line['purchase_order_line_id']);
                $input['lines'][] = ['product_id' => $orderLine->product_id, 'purchase_order_line_id' => $orderLine->id, 'quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost'] ?? null, 'serials' => $line['serials'] ?? [], 'restore_reversed_serials' => (bool) ($line['restore_reversed_serials'] ?? false)];
            }

            return $this->inventory->purchaseReceipt($actor, $input);
        });
    }

    public function activeBilling(ReceiptPortion $portion): array
    {
        $lines = SupplierBillLine::where('receipt_portion_id', $portion->id)->whereHas('bill', fn ($q) => $q->where('state', 'posted'))->get();

        return ['quantity' => InventoryDecimal::quantity(self::sum($lines->pluck('quantity'))), 'amount' => InventoryDecimal::money(self::sum($lines->pluck('amount')))];
    }

    private function billLines(PurchaseOrder $order, array $lines): array
    {
        $result = [];
        $receiptTotals = [];
        usort($lines, fn (array $a, array $b): int => (int) $a['receipt_portion_id'] <=> (int) $b['receipt_portion_id']);
        foreach ($lines as $line) {
            $portion = ReceiptPortion::with('document')->where('company_id', $order->company_id)->where('purchase_order_id', $order->id)->findOrFail($line['receipt_portion_id']);
            if ($portion->document->state !== 'posted' || $portion->document->reversed_at) {
                self::fail('Bills require posted, unreversed receipt quantities.', 'lines');
            }
            $quantity = InventoryDecimal::quantity($line['quantity']);
            $cost = InventoryDecimal::value($line['unit_cost']);
            if ($cost !== InventoryDecimal::value((string) $portion->unit_cost)) {
                self::fail('Bill unit cost must match the actual receipt cost. Price differences are outside this milestone.', 'lines');
            }
            $stockLine = $this->record(StockDocumentLine::class, $portion->line_id);
            $product = $this->record(Product::class, $stockLine->product_id);
            $product->load('unit');
            try {
                InventoryDecimal::of($quantity)->toScale($portion->serial_number !== null ? 0 : $product->unit->quantity_precision);
            } catch (RoundingNecessaryException) {
                self::fail('Billed quantity exceeds receipt unit precision.', 'lines');
            }
            $active = $this->activeBilling($portion);
            $cumulative = InventoryDecimal::of($active['quantity'])->plus($quantity);
            if (! InventoryDecimal::of($quantity)->isPositive() || $cumulative->isGreaterThan((string) $portion->quantity)) {
                self::fail('Billed quantity exceeds the unbilled receipt quantity.', 'lines');
            }
            if (! isset($receiptTotals[$portion->document_id])) {
                $raw = InventoryDecimal::of('0');
                $billed = InventoryDecimal::of('0');
                foreach (ReceiptPortion::where('document_id', $portion->document_id)->orderBy('id')->get() as $receiptPortion) {
                    $existing = $this->activeBilling($receiptPortion);
                    $raw = $raw->plus(InventoryDecimal::value((string) InventoryDecimal::of($existing['quantity'])->multipliedBy((string) $receiptPortion->unit_cost)));
                    $billed = $billed->plus($existing['amount']);
                }
                $receiptTotals[$portion->document_id] = ['value' => $raw, 'amount' => $billed];
            }
            $receiptTotal = $receiptTotals[$portion->document_id];
            $beforeValue = InventoryDecimal::value((string) InventoryDecimal::of($active['quantity'])->multipliedBy($cost));
            $afterValue = InventoryDecimal::value((string) $cumulative->multipliedBy($cost));
            $receiptTotal['value'] = $receiptTotal['value']->minus($beforeValue)->plus($afterValue);
            $target = InventoryDecimal::of(InventoryDecimal::money((string) $receiptTotal['value']));
            $amount = InventoryDecimal::money((string) $target->minus($receiptTotal['amount']));
            $receiptTotal['amount'] = $target;
            $receiptTotals[$portion->document_id] = $receiptTotal;
            if (InventoryDecimal::of($amount)->isNegative()) {
                self::fail('Rounding requires consolidating the remaining bills after voiding dependent bills.', 'lines');
            }
            $result[] = ['receipt_portion_id' => $portion->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'amount' => $amount];
        }

        return $result;
    }

    public function bill(User $actor, array $data, ?int $id = null): SupplierBill
    {
        return $this->foundation->change($actor, 'supplier-bills.create', function () use ($actor, $data, $id) {
            $this->access($actor, 'supplier-bills.view');
            $this->costs($actor);
            $order = $this->record(PurchaseOrder::class, (int) $data['purchase_order_id']);
            $this->access($actor, 'supplier-bills.create', $order->branch_id);

            $save = function (array $identity) use ($actor, $data, $order, $id): SupplierBill {
                $bill = $id ? $this->record(SupplierBill::class, $id) : new SupplierBill($identity);
                if ($id) {
                    $this->access($actor, 'supplier-bills.view', $bill->branch_id);
                    if ($bill->state !== 'draft') {
                        self::fail('Only draft bills can be edited.');
                    }
                    if ($this->billEditToken($bill) !== $data['edit_token']) {
                        self::fail('This draft changed. Reload before editing.', 'edit_token');
                    }
                }
                $lines = $this->billLines($order, $data['lines']);
                $referenceKey = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['reference'])));
                if (SupplierBill::where('company_id', $order->company_id)->where('supplier_id', $order->supplier_id)->where('reference_key', $referenceKey)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                    self::fail('This supplier invoice reference is already used, including retained voided bills.', 'reference');
                }
                $bill->fill([...$identity, 'supplier_id' => $order->supplier_id, 'purchase_order_id' => $order->id, 'branch_id' => $order->branch_id, 'supplier_name' => $order->supplier_name, 'currency' => $order->currency, 'reference' => $data['reference'], 'reference_key' => $referenceKey, 'invoice_date' => $data['invoice_date'], 'due_date' => $data['due_date'], 'state' => 'draft', 'total' => InventoryDecimal::money(self::sum(array_column($lines, 'amount'))), 'actor_id' => $actor->id, 'actor_name' => $actor->name])->save();
                if ($id) {
                    $bill->lines()->delete();
                }
                foreach ($lines as $line) {
                    $bill->lines()->create(['company_id' => $bill->company_id, ...$line]);
                }
                $this->audit($actor, $id ? 'bill.updated' : 'bill.drafted', $bill);

                return $bill;
            };

            return $id ? $save([]) : $this->remember(SupplierBill::class, $data, $save);
        });
    }

    public function billEditToken(SupplierBill $bill): string
    {
        return hash('sha256', json_encode([$bill->only(['reference', 'invoice_date', 'due_date', 'state', 'purchase_order_id', 'total']), $bill->lines()->orderBy('id')->get()->map->only(['id', 'receipt_portion_id', 'quantity', 'unit_cost', 'amount'])->all()], JSON_THROW_ON_ERROR));
    }

    public function allocated(string $column, int $id): string
    {
        return InventoryDecimal::money(self::sum(SupplierAllocation::where('company_id', $this->context->id())->where($column, $id)->whereNull('reversed_at')->pluck('amount')));
    }

    public function billAction(User $actor, int $id, string $action, ?string $reason): SupplierBill
    {
        return $this->foundation->change($actor, 'supplier-bills.'.$action, function () use ($actor, $id, $action, $reason) {
            $bill = $this->record(SupplierBill::class, $id);
            $this->access($actor, 'supplier-bills.view', $bill->branch_id);
            if ($action === 'post') {
                $this->costs($actor);
                if ($bill->state === 'posted') {
                    return $bill;
                }
                if ($bill->state !== 'draft') {
                    self::fail('Only draft bills can be posted.');
                }
                $order = $this->record(PurchaseOrder::class, $bill->purchase_order_id);
                $lines = $this->billLines($order, $bill->lines->map->only(['receipt_portion_id', 'quantity', 'unit_cost'])->all());
                foreach ($lines as $line) {
                    $bill->lines()->where('receipt_portion_id', $line['receipt_portion_id'])->firstOrFail()->update(['amount' => $line['amount']]);
                }
                $bill->update(['state' => 'posted', 'posted_at' => now(), 'total' => InventoryDecimal::money(self::sum(array_column($lines, 'amount')))]);
            } else {
                if ($bill->state === 'voided') {
                    return $bill;
                }
                if ($bill->state !== 'posted') {
                    self::fail('Only posted bills can be voided.');
                }
                if (! InventoryDecimal::of($this->allocated('supplier_bill_id', $id))->isZero()) {
                    self::fail('Reverse active payment allocations before voiding this bill.');
                }
                $bill->update(['state' => 'voided', 'voided_at' => now(), 'void_reason' => $reason]);
            }
            $this->audit($actor, 'bill.'.$action, $bill, $reason);

            return $bill;
        });
    }

    public function payment(User $actor, array $data): SupplierPayment
    {
        return $this->foundation->change($actor, 'supplier-payments.create', function () use ($actor, $data) {
            $this->access($actor, 'supplier-payments.view', (int) $data['branch_id']);
            $supplier = $this->supplier((int) $data['supplier_id']);
            $branch = $this->record(Branch::class, (int) $data['branch_id']);
            if (! $branch->is_active) {
                self::fail('Choose an active branch.', 'branch_id');
            }

            return $this->remember(SupplierPayment::class, $data, function ($identity) use ($actor, $data, $supplier) {
                if (! InventoryDecimal::of($data['amount'])->isPositive()) {
                    self::fail('Payment must be positive.', 'amount');
                }
                $payment = SupplierPayment::create([...$identity, ...collect($data)->only(['branch_id', 'payment_date', 'method', 'reference', 'notes'])->all(), 'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'currency' => $this->context->company->currency, 'amount' => InventoryDecimal::money($data['amount']), 'state' => 'draft', 'actor_id' => $actor->id, 'actor_name' => $actor->name]);
                $this->audit($actor, 'payment.drafted', $payment);

                return $payment;
            });
        });
    }

    public function paymentAction(User $actor, int $id, string $action, ?string $reason): SupplierPayment
    {
        return $this->foundation->change($actor, 'supplier-payments.'.$action, function () use ($actor, $id, $action, $reason) {
            $payment = $this->record(SupplierPayment::class, $id);
            $this->access($actor, 'supplier-payments.view', $payment->branch_id);
            if ($action === 'post') {
                if ($payment->state === 'posted') {
                    return $payment;
                }
                if ($payment->state !== 'draft') {
                    self::fail('Only draft payments can be posted.');
                }
                $payment->update(['state' => 'posted', 'posted_at' => now()]);
            } else {
                if ($payment->state === 'voided') {
                    return $payment;
                }
                if ($payment->state !== 'posted') {
                    self::fail('Only posted payments can be voided.');
                }
                if (! InventoryDecimal::of($this->allocated('supplier_payment_id', $id))->isZero()) {
                    self::fail('Reverse active allocations before voiding this payment.');
                }
                $payment->update(['state' => 'voided', 'voided_at' => now(), 'void_reason' => $reason]);
            }
            $this->audit($actor, 'payment.'.$action, $payment, $reason);

            return $payment;
        });
    }

    public function allocate(User $actor, int $id, array $data): SupplierAllocation
    {
        return $this->foundation->change($actor, 'supplier-allocations.create', function () use ($actor, $id, $data) {
            $this->access($actor, 'supplier-payments.view');
            $this->access($actor, 'supplier-bills.view');
            $payment = $this->record(SupplierPayment::class, $id);
            $bill = $this->record(SupplierBill::class, (int) $data['supplier_bill_id']);
            $this->access($actor, 'supplier-allocations.create', $payment->branch_id);
            $this->access($actor, 'supplier-bills.view', $bill->branch_id);

            return $this->remember(SupplierAllocation::class, ['supplier_payment_id' => $id, ...$data], function ($identity) use ($actor, $data, $payment, $bill) {
                if ($payment->state !== 'posted' || $bill->state !== 'posted' || $payment->supplier_id !== $bill->supplier_id || $payment->branch_id !== $bill->branch_id || $payment->currency !== $bill->currency) {
                    self::fail('Allocate only posted payments and bills for the same supplier, branch and currency.');
                }
                $amount = InventoryDecimal::money($data['amount']);
                $available = InventoryDecimal::of((string) $payment->amount)->minus($this->allocated('supplier_payment_id', $payment->id));
                $outstanding = InventoryDecimal::of((string) $bill->total)->minus($this->allocated('supplier_bill_id', $bill->id));
                if (! InventoryDecimal::of($amount)->isPositive() || InventoryDecimal::of($amount)->isGreaterThan($available) || InventoryDecimal::of($amount)->isGreaterThan($outstanding)) {
                    self::fail('Allocation exceeds the payment availability or bill outstanding.', 'amount');
                }
                $allocation = SupplierAllocation::create([...$identity, 'supplier_payment_id' => $payment->id, 'supplier_bill_id' => $bill->id, 'supplier_id' => $payment->supplier_id, 'branch_id' => $payment->branch_id, 'currency' => $payment->currency, 'amount' => $amount, 'actor_id' => $actor->id, 'actor_name' => $actor->name]);
                $this->audit($actor, 'allocation.created', $allocation);

                return $allocation;
            });
        });
    }

    public function reverseAllocation(User $actor, int $id, string $reason): SupplierAllocation
    {
        return $this->foundation->change($actor, 'supplier-allocations.reverse', function () use ($actor, $id, $reason) {
            $this->access($actor, 'supplier-payments.view');
            $this->access($actor, 'supplier-bills.view');
            $allocation = $this->record(SupplierAllocation::class, $id);
            $this->access($actor, 'supplier-allocations.reverse', $allocation->branch_id);
            if ($allocation->reversed_at) {
                return $allocation;
            }
            $allocation->update(['reversed_at' => now(), 'reversed_by' => $actor->name, 'reversal_reason' => $reason]);
            $this->audit($actor, 'allocation.reversed', $allocation, $reason);

            return $allocation;
        });
    }
}
