<?php

namespace App;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ServiceConsumption;
use App\Models\ServiceJob;
use App\Models\ServicePartReturn;
use App\Models\ServiceReservation;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;

class ServiceParts
{
    public function __construct(private ServiceAccess $scope, private InventoryService $stock, private ReservationGuard $guard) {}

    private function line(ServiceJob $job, Product $product): array
    {
        $estimate = $this->scope->approved($job);
        $line = collect($estimate->lines)->firstWhere('product_id', $product->id);
        if (! $line || $line['kind'] !== 'part' || $line['product_type'] !== $product->type || (int) $line['unit_id'] !== $product->unit_id) {
            SalesAccess::fail('The approved estimate must include this product and its current tracking/unit rules.', 'product_id');
        }

return $line;
    }

    private function quantity(Product $product, string $quantity): string
    {
        $product->loadMissing('unit');
        $q = InventoryDecimal::quantity($quantity);
        if (! $product->is_active || $product->type === 'service' || ! InventoryDecimal::of($q)->isPositive()) {
            SalesAccess::fail('Choose an active stock/serial product and positive quantity.', 'quantity');
        }try {
            InventoryDecimal::of($q)->toScale($product->type === 'serial' ? 0 : $product->unit->quantity_precision);
        } catch (RoundingNecessaryException) {
            SalesAccess::fail('Quantity exceeds unit precision.', 'quantity');
        }

return $q;
    }

    private function net(ServiceJob $job, int $product): string
    {
        $rows = ServiceConsumption::where('job_id', $job->id)->where('product_id', $product)->get();

        return InventoryDecimal::quantity((string) InventoryDecimal::of(SalesAccess::sum($rows->pluck('quantity'), 6))->minus(SalesAccess::sum($rows->pluck('returned_quantity'), 6)));
    }

    public function action(User $actor, int $id, string $action, array $data): ServiceJob
    {
        $permission = match ($action) {
            'reserve' => 'service.parts.reserve','release' => 'service.parts.release','consume' => 'service.parts.consume','part-return' => 'service.parts.return','install' => 'service.parts.install',default => abort(404)
        };

        return $this->scope->change($actor, $id, $permission, $action, $data, function (ServiceJob $job) use ($actor, $action, $data) {
            $this->scope->mutable($job);
            if ($job->invoice_id) {
                SalesAccess::fail('Posted job invoices block parts changes; a service-aware correction is required.');
            }switch ($action) {
                case 'reserve':$product = $this->scope->access->record(Product::class, (int) $data['product_id']);
                    $qty = $this->quantity($product, $data['quantity']);
                    $line = $this->line($job, $product);
                    $reserved = $this->sumRemaining(ServiceReservation::where('job_id', $job->id)->where('product_id', $product->id)->where('state', 'active')->get());
                    if (InventoryDecimal::of($this->net($job, $product->id))->plus($reserved)->plus($qty)->isGreaterThan($line['quantity'])) {
                        SalesAccess::fail('Reservation exceeds the approved remaining part scope.', 'quantity');
                    }$this->stock->location($actor, $job->location_id, true);
                    if (InventoryDecimal::of($qty)->isGreaterThan($this->guard->available($job->company_id, $product->id, $job->location_id))) {
                        SalesAccess::fail('Insufficient unreserved stock.', 'quantity');
                    }$ids = array_map('intval', $data['serial_ids'] ?? []);
                    if ($product->type === 'serial') {
                        if (! InventoryDecimal::of($qty)->isEqualTo(count($ids)) || count($ids) !== count(array_unique($ids))) {
                            SalesAccess::fail('Choose one distinct available serial per whole unit.', 'serial_ids');
                        }foreach ($ids as $serialId) {
                            $serial = ProductSerial::where('company_id', $job->company_id)->where('product_id', $product->id)->where('location_id', $job->location_id)->where('state', 'in_stock')->findOrFail($serialId);
                            $this->guard->reduction($job->company_id, $product->id, $job->location_id, (string) InventoryBalance::where('product_id', $product->id)->where('location_id', $job->location_id)->value('quantity'), [$serial->id]);
                            $this->reserve($actor, $job, $product->id, '1.000000', $serial->id);
                        }
                    } else {
                        if ($ids) {
                            SalesAccess::fail('Ordinary products do not accept serial identities.', 'serial_ids');
                        }$this->reserve($actor, $job, $product->id, $qty, null);
                    }break;
                case 'release':$reservation = ServiceReservation::where('company_id', $job->company_id)->where('job_id', $job->id)->findOrFail($data['reservation_id']);
                    if ($reservation->state !== 'active') {
                        SalesAccess::fail('Only an active unused reservation can be released.');
                    }$reservation->update(['remaining' => '0.000000', 'state' => 'released']);
                    break;
                case 'consume':if ($job->status !== 'In Progress') {
                    SalesAccess::fail('Parts consumption requires In Progress status.');
                }$reservation = ServiceReservation::where('company_id', $job->company_id)->where('job_id', $job->id)->lockForUpdate()->findOrFail($data['reservation_id']);
                    $product = $this->scope->access->record(Product::class, $reservation->product_id);
                    $qty = $this->quantity($product, $data['quantity']);
                    $line = $this->line($job, $product);
                    if ($reservation->state !== 'active' || InventoryDecimal::of($qty)->isGreaterThan((string) $reservation->remaining) || InventoryDecimal::of($this->net($job, $product->id))->plus($qty)->isGreaterThan($line['quantity'])) {
                        SalesAccess::fail('Consumption exceeds reservation or approved scope.', 'quantity');
                    }$serials = [];
                    if ($reservation->serial_id) {
                        $serial = ProductSerial::where('company_id', $job->company_id)->where('state', 'in_stock')->findOrFail($reservation->serial_id);
                        if (! InventoryDecimal::of($qty)->isEqualTo('1')) {
                            SalesAccess::fail('Consume the reserved serial as one whole unit.', 'quantity');
                        }$serials = [['id' => $serial->id, 'number' => $serial->number, 'cost' => (string) $serial->receipt_cost]];
                    }$remaining = InventoryDecimal::quantity((string) InventoryDecimal::of((string) $reservation->remaining)->minus($qty));
                    $reservation->update(['remaining' => $remaining, 'state' => InventoryDecimal::of($remaining)->isZero() ? 'consumed' : 'active']);
                    $installed = (bool) ($data['installed'] ?? false);
                    if ($installed) {
                        $this->scope->access->allow($actor, 'service.parts.install', $job->branch_id);
                    }$consumption = ServiceConsumption::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'reservation_id' => $reservation->id, 'product_id' => $product->id, 'location_id' => $reservation->location_id, 'quantity' => $qty, 'value' => '0.00000000', 'returned_quantity' => '0.000000', 'returned_value' => '0.00000000', 'installed' => $installed, 'serials' => $serials, ...$this->scope->access->actor($actor)]);
                    $this->stock->serviceMovement($actor, $consumption);
                    $job->qc = null;
                    break;
                case 'install':$consumption = ServiceConsumption::where('company_id', $job->company_id)->where('job_id', $job->id)->findOrFail($data['consumption_id']);
                    $consumption->update(['installed' => true]);
                    $job->qc = null;
                    break;
                case 'part-return':$consumption = ServiceConsumption::where('company_id', $job->company_id)->where('job_id', $job->id)->lockForUpdate()->findOrFail($data['consumption_id']);
                    if ($consumption->installed) {
                        SalesAccess::fail('Installed/used parts cannot be silently returned as sellable stock.');
                    }$product = $this->scope->access->record(Product::class, $consumption->product_id);
                    $qty = $this->quantity($product, $data['quantity']);
                    $cumulative = InventoryDecimal::of((string) $consumption->returned_quantity)->plus($qty);
                    if ($cumulative->isGreaterThan((string) $consumption->quantity)) {
                        SalesAccess::fail('Return exceeds unused consumed quantity.', 'quantity');
                    }$ids = array_map('intval', $data['serial_ids'] ?? []);
                    $serials = [];
                    if ($product->type === 'serial') {
                        $original = collect($consumption->serials)->keyBy('id');
                        $used = ServicePartReturn::where('consumption_id', $consumption->id)->get()->flatMap(fn ($r) => array_column($r->serials, 'id'))->all();
                        if (! InventoryDecimal::of($qty)->isEqualTo(count($ids)) || count($ids) !== count(array_unique($ids))) {
                            SalesAccess::fail('Choose exact originally consumed serials.', 'serial_ids');
                        }foreach ($ids as $serialId) {
                            if (! $original->has($serialId) || in_array($serialId, $used, true)) {
                                SalesAccess::fail('Serial is not an unreturned original consumption.', 'serial_ids');
                            }$serials[] = $original[$serialId];
                        }$value = SalesAccess::sum(array_column($serials, 'cost'), 8);
                    } else {
                        if ($ids) {
                            SalesAccess::fail('Ordinary parts cannot accept serial identities.');
                        }$value = InventoryDecimal::value((string) InventoryDecimal::of((string) $consumption->value)->multipliedBy($cumulative)->dividedBy((string) $consumption->quantity, 8, RoundingMode::HALF_UP)->minus((string) $consumption->returned_value));
                    }$return = ServicePartReturn::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'consumption_id' => $consumption->id, 'quantity' => $qty, 'value' => $value, 'serials' => $serials, 'reason' => $data['reason'], ...$this->scope->access->actor($actor)]);
                    $this->stock->serviceMovement($actor, $return);
                    $consumption->update(['returned_quantity' => InventoryDecimal::quantity((string) $cumulative), 'returned_value' => InventoryDecimal::value((string) InventoryDecimal::of((string) $consumption->returned_value)->plus($value))]);
                    $job->qc = null;
                    $job->status = 'In Progress';
                    break;
            }$job->save();
        });
    }

    private function reserve(User $actor, ServiceJob $job, int $product, string $quantity, ?int $serial): void
    {
        ServiceReservation::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'product_id' => $product, 'location_id' => $job->location_id, 'serial_id' => $serial, 'quantity' => $quantity, 'remaining' => $quantity, 'state' => 'active', ...$this->scope->access->actor($actor)]);
    }

    private function sumRemaining($rows): string
    {
        return SalesAccess::sum($rows->pluck('remaining'), 6);
    }

    public function releaseAll(User $actor,ServiceJob $job): void
    {
        foreach (ServiceReservation::where('job_id',$job->id)->where('state','active')->get() as $r) {
            $r->update(['remaining' => '0.000000', 'state' => 'released']);
            $this->scope->event($actor,$job,'reservation_released','Cancellation releases unused reservation',['reservation_id' => $r->id]);
        }
    }
}
