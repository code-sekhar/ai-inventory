<?php

namespace App;

use App\Models\ServiceConsumption;
use App\Models\ServiceJob;
use App\Models\ServicePartReturn;
use App\Models\StockDocument;
use App\Models\User;

class ServiceStockWorkflow
{
    public function __construct(private ServiceAccess $access) {}

    public function lock(StockDocument $doc): void
    {
        if (! in_array($doc->kind, ['service_issue', 'service_return'], true)) {
            return;
        }$source = $this->source($doc);
        ServiceJob::whereKey($source->job_id)->lockForUpdate()->firstOrFail();
    }

    private function source(StockDocument $doc): ServiceConsumption|ServicePartReturn
    {
        return $doc->kind === 'service_issue' ? ServiceConsumption::where('company_id', $doc->company_id)->findOrFail($doc->service_consumption_id) : ServicePartReturn::where('company_id', $doc->company_id)->findOrFail($doc->service_part_return_id);
    }

    public function validate(User $actor, StockDocument $doc): void
    {
        if (! in_array($doc->kind, ['service_issue', 'service_return'], true)) {
            return;
        }$source = $this->source($doc);
        $job = $this->access->job($actor, $source->job_id, $doc->kind === 'service_issue' ? 'service.parts.consume' : 'service.parts.return', true);
        $this->access->mutable($job);
        if ($job->invoice_id) {
            SalesAccess::fail('Invoiced job parts need a service-aware correction; this workflow is blocked.');
        }$consumption = $source instanceof ServiceConsumption ? $source : ServiceConsumption::findOrFail($source->consumption_id);
        if ($doc->branch_id !== $job->branch_id || $doc->location_id !== $consumption->location_id || $doc->lines->count() !== 1) {
            SalesAccess::fail('Stock document does not match the service source.');
        }$line = $doc->lines->sole();
        if ($line->product_id !== $consumption->product_id || ! InventoryDecimal::of((string) $line->quantity)->isEqualTo($source->quantity)) {
            SalesAccess::fail('Stock quantities do not match service source.');
        }if ($doc->kind === 'service_return' && ! InventoryDecimal::of((string) $line->return_value)->isEqualTo($source->value)) {
            SalesAccess::fail('Return cost does not match the original consumption.');
        }
    }

    public function posted(StockDocument $doc): void
    {
        if ($doc->kind !== 'service_issue') {
            return;
        }$source = $this->source($doc);
        $source->update(['value' => InventoryDecimal::value((string) InventoryDecimal::of((string) $doc->lines->sole()->value_change)->negated()), 'document_id' => $doc->id]);
    }
}
