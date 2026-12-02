<?php

namespace App;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ServiceReservation;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Schema;

class SalesCalculator
{
    public function __construct(private SalesAccess $access, private InventoryService $inventory) {}

    public function calculate(User $actor, array $data): array
    {
        $location = $this->inventory->location($actor, (int) $data['location_id'], true);
        $this->access->allow($actor, 'pos.use', $location->branch_id, true);
        $lines = [];
        $position = 0;
        foreach ($data['lines'] as $input) {
            $product = $this->access->record(Product::class, (int) $input['product_id']);
            $product->load('unit');
            if (! $product->is_active) {
                SalesAccess::fail('Choose active products.', 'lines');
            }$quantity = InventoryDecimal::quantity($input['quantity']);
            if (! InventoryDecimal::of($quantity)->isPositive()) {
                SalesAccess::fail('Quantities must be positive.', 'lines');
            }try {
                InventoryDecimal::of($quantity)->toScale($product->type === 'serial' ? 0 : $product->unit->quantity_precision);
            } catch (RoundingNecessaryException) {
                SalesAccess::fail('Quantity exceeds unit precision; serial quantities must be whole.', 'lines');
            }$price = InventoryDecimal::money($input['unit_price'] ?? (string) $product->selling_price);
            if (! InventoryDecimal::of($price)->isEqualTo((string) $product->selling_price) && ! $actor->can('sales.price_override')) {
                SalesAccess::fail('The selling price changed or price override is not authorized. Refresh the cart.', 'lines');
            }$discount = InventoryDecimal::money($input['line_discount'] ?? '0');
            $gross = InventoryDecimal::money((string) InventoryDecimal::of($quantity)->multipliedBy($price));
            if (InventoryDecimal::of($discount)->isNegative() || InventoryDecimal::of($discount)->isGreaterThan($gross)) {
                SalesAccess::fail('Line discount exceeds the line amount.', 'lines');
            }if (! InventoryDecimal::of($discount)->isZero()) {
                $this->access->allow($actor, 'sales.discounts');
            }$serials = [];
            $ids = array_map('intval', $input['serial_ids'] ?? []);
            sort($ids);
            if ($product->type === 'serial') {
                if (! InventoryDecimal::of($quantity)->isEqualTo(count($ids)) || count($ids) !== count(array_unique($ids))) {
                    SalesAccess::fail('Select one distinct serial per whole unit.', 'lines');
                }foreach ($ids as $id) {
                    $serial = ProductSerial::where('company_id', $product->company_id)->where('product_id', $product->id)->where('location_id', $location->id)->where('state', 'in_stock')->find($id);
                    if (! $serial || (Schema::hasTable('service_reservations') && ServiceReservation::where('company_id', $product->company_id)->where('serial_id', $serial->id)->where('state', 'active')->exists())) {
                        SalesAccess::fail('A selected serial is unavailable at this location.', 'lines');
                    }$serials[] = ['id' => $serial->id, 'number' => $serial->number, 'cost' => (string) $serial->receipt_cost];
                }
            } elseif ($ids !== []) {
                SalesAccess::fail('Only serial products accept serial selection.', 'lines');
            }
            $lines[] = ['product_id' => $product->id, 'position' => ++$position, 'name' => $product->name, 'sku' => $product->sku, 'product_type' => $product->type, 'unit_id' => $product->unit_id, 'unit_code' => $product->unit->code, 'quantity_precision' => $product->type === 'serial' ? 0 : $product->unit->quantity_precision, 'quantity' => $quantity, 'unit_price' => $price, 'gross' => $gross, 'line_discount' => $discount, 'order_discount' => '0.00', 'net' => InventoryDecimal::money((string) InventoryDecimal::of($gross)->minus($discount)), 'serials' => $serials];
        }
        $eligible = SalesAccess::sum(array_column($lines, 'net'));
        $orderDiscount = InventoryDecimal::money($data['order_discount'] ?? '0');
        if (InventoryDecimal::of($orderDiscount)->isNegative() || InventoryDecimal::of($orderDiscount)->isGreaterThan($eligible)) {
            SalesAccess::fail('Order discount exceeds eligible amounts.', 'order_discount');
        }if (! InventoryDecimal::of($orderDiscount)->isZero()) {
            $this->access->allow($actor, 'sales.discounts');
        }$cumulative = InventoryDecimal::of('0');
        $previous = InventoryDecimal::of('0');
        foreach ($lines as &$line) {
            $cumulative = $cumulative->plus($line['net']);
            $target = InventoryDecimal::of($eligible)->isZero() ? InventoryDecimal::of('0') : InventoryDecimal::of(InventoryDecimal::money((string) InventoryDecimal::of($orderDiscount)->multipliedBy($cumulative)->dividedBy($eligible, 2, RoundingMode::HALF_UP)));
            $line['order_discount'] = InventoryDecimal::money((string) $target->minus($previous));
            $line['net'] = InventoryDecimal::money((string) InventoryDecimal::of($line['net'])->minus($line['order_discount']));
            $previous = $target;
        }unset($line);

        return ['location' => $location, 'lines' => $lines, 'gross' => SalesAccess::sum(array_column($lines, 'gross')), 'line_discount' => SalesAccess::sum(array_column($lines, 'line_discount')), 'order_discount' => $orderDiscount, 'total' => SalesAccess::sum(array_column($lines, 'net'))];
    }

    public function publicQuote(User $actor, array $data): array
    {
        $result = $this->calculate($actor, $data);
        unset($result['location']);
        $result['lines'] = array_map(function ($line) {
            $line['serials'] = array_map(fn ($s) => ['id' => $s['id'], 'number' => $s['number']], $line['serials']);

            return $line;
        }, $result['lines']);

        return $result;
    }
}
