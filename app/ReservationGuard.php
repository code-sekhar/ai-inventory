<?php
namespace App;
use App\Models\{ServiceReservation,InventoryBalance};
use Illuminate\Support\Facades\{DB,Schema};
class ReservationGuard {
 public function reserved(int $company,int $product,int $location):string {if(!Schema::hasTable('service_reservations')){return '0.000000';}$q=ServiceReservation::where('company_id',$company)->where('product_id',$product)->where('location_id',$location)->where('state','active');if(DB::getDriverName()==='sqlite'){DB::connection()->getPdo()->sqliteCreateAggregate('reservation_sum',fn($s,$n,$v)=>(string)InventoryDecimal::of($s??'0')->plus((string)$v),fn($s,$n)=>$s??'0',1);$value=$q->selectRaw('reservation_sum(remaining) as total')->value('total');}else{$value=$q->sum('remaining');}return InventoryDecimal::quantity((string)($value??'0'));}
 public function available(int $company,int $product,int $location):string {$quantity=InventoryBalance::where('company_id',$company)->where('product_id',$product)->where('location_id',$location)->value('quantity')??'0';return InventoryDecimal::quantity((string)InventoryDecimal::of((string)$quantity)->minus($this->reserved($company,$product,$location)));}
 public function reduction(int $company,int $product,int $location,string $after,array $serialIds=[]):void {if(InventoryDecimal::of($after)->isLessThan($this->reserved($company,$product,$location))){SalesAccess::fail('This issue or reversal would consume stock reserved for service jobs. Release or settle the reservations first.','lines');}if($serialIds&&Schema::hasTable('service_reservations')&&ServiceReservation::where('company_id',$company)->whereIn('serial_id',$serialIds)->where('state','active')->exists()){SalesAccess::fail('A selected serial is reserved for a service job.','lines');}}
}
