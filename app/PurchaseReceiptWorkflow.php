<?php

namespace App;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\ReceiptPortion;
use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use App\Models\Supplier;
use App\Models\SupplierBillLine;
use App\Models\User;

class PurchaseReceiptWorkflow
{
    public function __construct(private CompanyContext $context) {}

    public function lock(StockDocument $document): void
    {
        if ($document->kind !== 'purchase') {
            return;
        }
        $order = PurchaseOrder::where('company_id', $document->company_id)->findOrFail($document->purchase_order_id);
        Supplier::where('company_id', $document->company_id)->whereKey($order->supplier_id)->lockForUpdate()->firstOrFail();
        PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    public function validate(User $actor, StockDocument $document, bool $reverse = false): void
    {
        if ($document->kind !== 'purchase') {
            return;
        }
        $order = PurchaseOrder::where('company_id', $document->company_id)->findOrFail($document->purchase_order_id);
        abort_unless($actor->can($reverse ? 'receipts.reverse' : 'receipts.post') && $this->context->canAccessBranch($actor, $order->branch_id), 403);
        if (! Supplier::findOrFail($order->supplier_id)->is_active) {
            PurchasingService::fail('Activate the supplier before posting or reversing a receipt.');
        }
        if (! $reverse && $order->state !== 'confirmed') {
            PurchasingService::fail('Only confirmed open orders may receive goods.');
        }
        if ($order->location_id !== $document->location_id || $order->branch_id !== $document->branch_id) {
            PurchasingService::fail('Receipt destination does not match its purchase order.');
        }
        if ($reverse) {
            if (SupplierBillLine::whereIn('receipt_portion_id', ReceiptPortion::where('document_id', $document->id)->select('id'))->whereHas('bill', fn ($q) => $q->where('state', 'posted'))->exists()) {
                PurchasingService::fail('Reverse payment allocations, then void linked posted bills before reversing this receipt.');
            }

            return;
        }
        foreach ($document->lines as $line) {
            $ordered = $order->lines()->whereKey($line->purchase_order_line_id)->where('product_id', $line->product_id)->firstOrFail();
            if ($ordered->unit_id !== $line->unit_id || $ordered->product_type !== $line->product_type) {
                PurchasingService::fail('Receipt product tracking does not match the confirmed order.');
            }
            if (InventoryDecimal::of((string) $ordered->received_quantity)->plus($line->quantity)->isGreaterThan((string) $ordered->quantity)) {
                PurchasingService::fail('Received quantity exceeds the remaining ordered quantity.', 'lines');
            }
        }
    }

    public function posted(StockDocument $document): void
    {
        if ($document->kind !== 'purchase') {
            return;
        }
        foreach ($document->lines as $line) {
            $base = ['company_id' => $document->company_id, 'document_id' => $document->id, 'line_id' => $line->id, 'purchase_order_id' => $document->purchase_order_id];
            $ordered = PurchaseOrderLine::findOrFail($line->purchase_order_line_id);
            if ($line->product_type === 'serial') {
                foreach ($line->serials as $serial) {
                    ReceiptPortion::create([...$base, 'serial_number' => $serial['number'], 'label' => $ordered->sku.' · '.$serial['number'], 'quantity' => '1.000000', 'unit_cost' => $serial['cost']]);
                }
            } else {
                ReceiptPortion::create([...$base, 'serial_number' => null, 'label' => $ordered->sku.' · '.$ordered->product_name, 'quantity' => $line->quantity, 'unit_cost' => $line->unit_cost]);
            }
        }
        $this->refresh($document);
    }

    public function refresh(StockDocument $document): void
    {
        if ($document->kind !== 'purchase') {
            return;
        }
        foreach (PurchaseOrderLine::where('purchase_order_id', $document->purchase_order_id)->get() as $line) {
            $quantities = StockDocumentLine::where('purchase_order_line_id', $line->id)->whereHas('document', fn ($q) => $q->where('kind', 'purchase')->where('state', 'posted')->whereNull('reversed_at'))->pluck('quantity');
            PurchaseOrderLine::whereKey($line->id)->update(['received_quantity' => InventoryDecimal::quantity(PurchasingService::sum($quantities))]);
        }
    }
}
