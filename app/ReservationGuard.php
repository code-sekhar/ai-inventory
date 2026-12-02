<?php

namespace App;

use App\Models\InventoryBalance;
use App\Models\ServiceReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReservationGuard
{
    public function reserved(int $company, int $product, int $location): string
    {
        if (! Schema::hasTable('service_reservations')) {
            return '0.000000';
        }$q = ServiceReservation::where('company_id', $company)->where('product_id', $product)->where('location_id', $location)->where('state', 'active');
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateAggregate('reservation_sum', fn ($s, $n, $v) => (string) InventoryDecimal::of($s ?? '0')->plus((string) $v), fn ($s, $n) => $s ?? '0', 1);
            $value = $q->selectRaw('reservation_sum(remaining) as total')->value('total');
        } else {
            $value = $q->sum('remaining');
        }

return InventoryDecimal::quantity((string) ($value ?? '0'));
    }

    public function available(int $company, int $product, int $location): string
    {
        $quantity = InventoryBalance::where('company_id', $company)->where('product_id', $product)->where('location_id', $location)->value('quantity') ?? '0';

        return InventoryDecimal::quantity((string) InventoryDecimal::of((string) $quantity)->minus($this->reserved($company, $product, $location)));
    }

    public function reduction(int $company, int $product, int $location, string $after, array $serialIds = []): void
    {
        if (InventoryDecimal::of($after)->isLessThan($this->reserved($company, $product, $location))) {
            SalesAccess::fail('This issue or reversal would consume stock reserved for service jobs. Release or settle the reservations first.', 'lines');
        }if ($serialIds && Schema::hasTable('service_reservations') && ServiceReservation::where('company_id', $company)->whereIn('serial_id', $serialIds)->where('state', 'active')->exists()) {
            SalesAccess::fail('A selected serial is reserved for a service job.', 'lines');
        }
    }

    public function addReserved($query, string $companyColumn, string $productColumn, string|int $location): void
    {
        if (! Schema::hasTable('service_reservations')) {
            $query->selectRaw("'0.000000' as reserved_quantity");

            return;
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateAggregate('reservation_sum', fn ($s, $n, $v) => (string) InventoryDecimal::of($s ?? '0')->plus((string) $v), fn ($s, $n) => $s ?? '0', 1);
        }
        $sub = ServiceReservation::selectRaw(DB::getDriverName() === 'sqlite' ? "COALESCE(reservation_sum(remaining),'0')" : 'COALESCE(SUM(remaining),0)')->whereColumn('company_id', $companyColumn)->whereColumn('product_id', $productColumn)->where('state', 'active');
        is_int($location) ? $sub->where('location_id', $location) : $sub->whereColumn('location_id', $location);
        $query->selectSub($sub, 'reserved_quantity');
    }

    public function excludeReservedSerials($query, int $company): void
    {
        if (Schema::hasTable('service_reservations')) {
            $query->whereNotIn('id',ServiceReservation::where('company_id',$company)->where('state','active')->whereNotNull('serial_id')->select('serial_id'));
        }
    }
}
