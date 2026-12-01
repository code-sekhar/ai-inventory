<?php

namespace App;

use App\Models\PurchaseOrder;
use App\Models\ReceiptPortion;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Models\SupplierAllocation;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class PurchasingRead
{
    public function __construct(private CompanyContext $context, private PurchasingService $service, private InventoryService $inventory, private InventoryRead $stock) {}

    public function permission(string $section): string
    {
        return match ($section) {
            'suppliers' => 'suppliers.view','orders' => 'purchases.view','receipts' => 'inventory.view','bills' => 'supplier-bills.view','payments' => 'supplier-payments.view','payables' => 'payables.view',default => abort(404)
        };
    }

    public function query(User $actor, string $section): Builder
    {
        $this->service->access($actor, $this->permission($section));
        if ($section === 'payables') {
            $this->service->access($actor, 'supplier-bills.view');
            $this->service->access($actor, 'supplier-payments.view');
        }
        $class = match ($section) {
            'suppliers' => Supplier::class,'orders' => PurchaseOrder::class,'receipts' => StockDocument::class,'bills','payables' => SupplierBill::class,'payments' => SupplierPayment::class
        };
        $q = $class::where('company_id', $this->context->id());
        if ($section !== 'suppliers') {
            $q->whereIn('branch_id', $this->context->branches($actor)->pluck('id'))->when($this->context->branch, fn ($q) => $q->where('branch_id', $this->context->branch->id));
        }
        if ($section === 'receipts') {
            $q->where('kind', 'purchase');
        }

        return $q;
    }

    public function supplier(Supplier $supplier): array
    {
        return $supplier->only(['id', 'code', 'name', 'contact_person', 'phone', 'email', 'address', 'tax_identifier', 'payment_terms', 'is_active']);
    }

    public function order(PurchaseOrder $order, User $actor, bool $details = false): array
    {
        $cost = $actor->can('products.view_cost');
        $lines = $order->lines;
        $qty = InventoryDecimal::quantity(PurchasingService::sum($lines->pluck('quantity')));
        $received = InventoryDecimal::quantity(PurchasingService::sum($lines->pluck('received_quantity')));
        $row = $order->only(['id', 'supplier_id', 'branch_id', 'location_id', 'reference', 'supplier_name', 'currency', 'notes', 'state', 'version', 'close_reason', 'confirmed_at', 'closed_at', 'actor_name']);
        $row += ['order_date' => $order->order_date->toDateString(), 'expected_date' => $order->expected_date?->toDateString(), 'line_count' => $lines->count(), 'completed_lines' => $lines->filter(fn ($l) => InventoryDecimal::of((string) $l->received_quantity)->isEqualTo((string) $l->quantity))->count(), 'progress' => InventoryDecimal::of($received)->isZero() ? 'Not received' : (InventoryDecimal::of($received)->isEqualTo($qty) ? 'Fully received' : 'Partially received')];
        if ($cost) {
            $row['total'] = $order->total;
        }
        if ($details) {
            $row['supplier_snapshot'] = $order->supplier_snapshot;
            $row['lines'] = $lines->map(fn ($l) => [...$l->only(['id', 'product_id', 'product_name', 'sku', 'product_type', 'unit_code', 'quantity', 'received_quantity']), 'remaining_quantity' => InventoryDecimal::quantity((string) InventoryDecimal::of((string) $l->quantity)->minus((string) $l->received_quantity)), ...$cost ? $l->only(['unit_cost', 'amount']) : []])->all();
        }

        return $row;
    }

    public function bill(SupplierBill $bill, User $actor, bool $details = false): array
    {
        $this->service->access($actor, 'supplier-bills.view', $bill->branch_id);
        $allocated = $bill->state === 'posted' ? $this->service->allocated('supplier_bill_id', $bill->id) : '0.00';
        $outstanding = $bill->state === 'posted' ? InventoryDecimal::money((string) InventoryDecimal::of((string) $bill->total)->minus($allocated)) : '0.00';
        $row = [...$bill->only(['id', 'supplier_id', 'purchase_order_id', 'branch_id', 'supplier_name', 'reference', 'state', 'currency', 'total', 'actor_name', 'void_reason']), 'invoice_date' => $bill->invoice_date->toDateString(), 'due_date' => $bill->due_date->toDateString(), 'allocated' => $allocated, 'outstanding' => $outstanding, 'overdue' => $bill->state === 'posted' && InventoryDecimal::of($outstanding)->isPositive() && $bill->due_date->toDateString() < now($this->context->company->timezone)->toDateString()];
        if ($details) {
            $row['lines'] = $bill->lines()->with('portion')->get()->map(fn ($l) => ['id' => $l->id, 'label' => $l->portion->label, 'receipt_portion_id' => $l->receipt_portion_id, 'quantity' => $l->quantity, 'amount' => $l->amount, ...$this->inventory->valuation($actor) ? ['unit_cost' => $l->unit_cost] : []])->all();
            $row['allocations'] = $actor->can('supplier-payments.view') ? $this->allocations($actor, 'supplier_bill_id', $bill->id) : [];
        }

        return $row;
    }

    public function payment(SupplierPayment $payment, User $actor, bool $details = false): array
    {
        $this->service->access($actor, 'supplier-payments.view', $payment->branch_id);
        $allocated = $payment->state === 'posted' ? $this->service->allocated('supplier_payment_id', $payment->id) : '0.00';
        $row = [...$payment->only(['id', 'supplier_id', 'branch_id', 'supplier_name', 'reference', 'state', 'currency', 'amount', 'method', 'notes', 'actor_name', 'void_reason']), 'payment_date' => $payment->payment_date->toDateString(), 'allocated' => $allocated, 'unallocated_credit' => $payment->state === 'posted' ? InventoryDecimal::money((string) InventoryDecimal::of((string) $payment->amount)->minus($allocated)) : '0.00'];
        if ($details) {
            $row['allocations'] = $actor->can('supplier-bills.view') ? $this->allocations($actor, 'supplier_payment_id', $payment->id) : [];
        }

        return $row;
    }

    private function allocations(User $actor, string $column, int $id): array
    {
        return SupplierAllocation::where('company_id', $this->context->id())->where($column, $id)->latest('id')->get()->map(fn ($a) => $a->only(['id', 'supplier_bill_id', 'supplier_payment_id', 'amount', 'actor_name', 'reversed_at', 'reversed_by', 'reversal_reason', 'created_at']))->all();
    }

    public function list(Request $request, string $section): array
    {
        $actor = $request->user();
        $q = $this->query($actor, $section);
        $search = mb_substr((string) $request->query('search', ''), 0, 160);
        $status = (string) $request->query('status', '');
        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $q->where(fn ($q) => $q->whereRaw('LOWER('.($section === 'suppliers' ? 'name' : 'reference').') LIKE ?', [$term])->orWhereRaw('LOWER('.($section === 'suppliers' ? 'code' : ($section === 'receipts' ? 'reason' : 'supplier_name')).') LIKE ?', [$term]));
        }
        if ($request->query('supplier_id') && $section !== 'receipts' && $section !== 'suppliers') {
            $q->where('supplier_id', (int) $request->query('supplier_id'));
        }
        if ($request->query('purchase_order_id') && in_array($section, ['receipts', 'bills'], true)) {
            $q->where('purchase_order_id', (int) $request->query('purchase_order_id'));
        }
        if ($section === 'suppliers' && in_array($status, ['active', 'inactive'], true)) {
            $q->where('is_active', $status === 'active');
        } elseif (in_array($status, ['draft', 'confirmed', 'closed', 'cancelled', 'posted', 'voided'], true)) {
            $q->where('state', $status);
        }
        $sort = $request->query('sort') === 'oldest' ? 'asc' : 'desc';
        $map = fn ($r) => match ($section) {
            'suppliers' => $this->supplier($r),'orders' => $this->order($r, $actor),'receipts' => $this->stock->document($r, $actor), 'bills','payables' => $this->bill($r, $actor),'payments' => $this->payment($r, $actor)
        };
        if ($section === 'orders') {
            $q->with('lines');
        }
        if ($section === 'payables') {
            $rows = $q->where('state', 'posted')->orderBy('id', $sort)->get()->map($map)->filter(fn ($r) => InventoryDecimal::of($r['outstanding'])->isPositive())->filter(fn ($r) => $status !== 'overdue' || $r['overdue'])->filter(fn ($r) => $status !== 'due' || $r['due_date'] <= now($this->context->company->timezone)->toDateString())->values();
            $page = max(1, (int) $request->query('page', 1));
            $records = new LengthAwarePaginator($rows->forPage($page, 15)->values(), $rows->count(), 15, $page, ['path' => $request->url(), 'query' => $request->query()]);
        } else {
            $records = $q->orderBy('id', $sort)->paginate(15)->withQueryString()->through($map);
        }

        return ['records' => $records, 'filters' => ['search' => $search, 'status' => $status, 'sort' => $sort === 'asc' ? 'oldest' : 'newest', 'supplier_id' => (string) $request->query('supplier_id', ''), 'purchase_order_id' => (string) $request->query('purchase_order_id', '')]];
    }

    public function portions(User $actor, int $orderId): array
    {
        $this->service->costs($actor);
        $order = $this->service->record(PurchaseOrder::class, $orderId);
        $this->service->access($actor, 'supplier-bills.create', $order->branch_id);

        return ReceiptPortion::where('company_id', $this->context->id())->where('purchase_order_id', $orderId)->whereHas('document', fn ($q) => $q->where('state', 'posted')->whereNull('reversed_at'))->get()->map(function ($p) {
            $active = $this->service->activeBilling($p);

            return [...$p->only(['id', 'label', 'unit_cost', 'serial_number']), 'remaining_quantity' => InventoryDecimal::quantity((string) InventoryDecimal::of((string) $p->quantity)->minus($active['quantity']))];
        })->filter(fn ($p) => InventoryDecimal::of($p['remaining_quantity'])->isPositive())->values()->all();
    }

    public function statement(User $actor, Supplier $supplier): array
    {
        $this->service->access($actor, 'payables.view');
        $bills = $this->query($actor, 'bills')->where('supplier_id', $supplier->id)->orderBy('id')->get()->map(fn ($b) => $this->bill($b, $actor));
        $payments = $this->query($actor, 'payments')->where('supplier_id', $supplier->id)->orderBy('id')->get()->map(fn ($p) => $this->payment($p, $actor));

        return ['bills' => $bills->take(-20)->values(), 'payments' => $payments->take(-20)->values(), 'gross_unpaid' => InventoryDecimal::money(PurchasingService::sum($bills->pluck('outstanding'))), 'unallocated_credits' => InventoryDecimal::money(PurchasingService::sum($payments->pluck('unallocated_credit'))), 'posted_bills' => InventoryDecimal::money(PurchasingService::sum($bills->where('state', 'posted')->pluck('total'))), 'recorded_payments' => InventoryDecimal::money(PurchasingService::sum($payments->where('state', 'posted')->pluck('amount'))), 'active_allocations' => InventoryDecimal::money(PurchasingService::sum($payments->where('state', 'posted')->pluck('allocated'))), 'history_limit' => 20];
    }
}
