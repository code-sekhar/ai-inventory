<?php

namespace App;

use App\Models\SalesInvoice;
use App\Models\SalesLine;
use App\Models\SalesReturn;
use App\Models\SalesReturnLine;
use App\Models\StockDocument;
use App\Models\User;

class SalesStockWorkflow
{
    public function __construct(private SalesAccess $access) {}

    public function lock(StockDocument $document): void
    {
        if ($document->kind === 'sale') {
            SalesInvoice::where('company_id', $document->company_id)->whereKey($document->sale_id)->lockForUpdate()->firstOrFail();
        } elseif ($document->kind === 'sale_return') {
            SalesReturn::where('company_id', $document->company_id)->whereKey($document->sales_return_id)->lockForUpdate()->firstOrFail();
        }
    }

    public function validate(User $actor, StockDocument $document): void
    {
        if (! in_array($document->kind, ['sale', 'sale_return'], true)) {
            return;
        }$isSale = $document->kind === 'sale';
        $source = $this->access->record($isSale ? SalesInvoice::class : SalesReturn::class, $isSale ? $document->sale_id : $document->sales_return_id);
        $this->access->allow($actor, $isSale ? 'sales.post' : 'returns.post', $document->branch_id, true);
        if ($source->state !== 'draft' || $source->branch_id !== $document->branch_id) {
            SalesAccess::fail('Stock source is not an authorized draft sales document.');
        }$sale = $isSale ? $source : $this->access->record(SalesInvoice::class, $source->sale_id);
        if ($sale->location_id !== $document->location_id) {
            SalesAccess::fail('Use the original authorized sale location.');
        }foreach ($document->lines as $line) {
            $original = $isSale ? $sale->lines()->findOrFail($line->sale_line_id) : SalesReturnLine::where('return_id', $source->id)->findOrFail($line->sales_return_line_id);
            $saleLine = $isSale ? $original : $this->access->record(SalesLine::class, $original->sale_line_id);
            if ($saleLine->product_id !== $line->product_id || ! InventoryDecimal::of((string) $original->quantity)->isEqualTo($line->quantity) || (! $isSale && ($original->disposition !== 'restock' || ! InventoryDecimal::of((string) $original->restock_value)->isEqualTo($line->return_value)))) {
                SalesAccess::fail('Stock lines do not match the immutable sales source.');
            }
        }
    }

    public function posted(StockDocument $document): void
    {
        if ($document->kind !== 'sale') {
            return;
        }foreach ($document->lines as $line) {
            SalesLine::where('company_id', $document->company_id)->whereKey($line->sale_line_id)->firstOrFail()->update(['issue_value' => InventoryDecimal::value((string) InventoryDecimal::of((string) $line->value_change)->negated())]);
        }
    }
}
