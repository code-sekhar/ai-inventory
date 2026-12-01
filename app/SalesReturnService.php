<?php

namespace App;

use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\SalesReturnLine;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;

class SalesReturnService
{
    public function __construct(private SalesAccess $access, private InventoryService $inventory, private SalesFinanceService $finance) {}

    public function post(User $actor, int $saleId, array $data): SalesReturn
    {
        return $this->access->change($actor, 'returns.post', function () use ($actor, $saleId, $data) {
            $sale = $this->access->record(SalesInvoice::class, $saleId);
            if ($sale->service_job_id) {SalesAccess::fail('Service-job invoices require a service-aware correction. Generic POS returns are not supported.');}
            $this->access->allow($actor, 'sales.view', $sale->branch_id);
            $this->access->allow($actor, 'returns.post', $sale->branch_id, true);
            if ($sale->state !== 'posted') {
                SalesAccess::fail('Returns require a posted original invoice.');
            }

            return $this->access->memo(SalesReturn::class, $actor, ['sale_id' => $saleId, ...$data], function ($identity) use ($actor, $sale, $data) {
                $lines = [];
                foreach ($data['lines'] as $input) {
                    $line = $sale->lines()->findOrFail($input['sale_line_id']);
                    $quantity = InventoryDecimal::quantity($input['quantity']);
                    $cumulative = InventoryDecimal::of((string) $line->returned_quantity)->plus($quantity);
                    if (! InventoryDecimal::of($quantity)->isPositive() || $cumulative->isGreaterThan((string) $line->quantity)) {
                        SalesAccess::fail('Return quantity exceeds the remaining sold quantity.', 'lines');
                    }try {
                        InventoryDecimal::of($quantity)->toScale($line->quantity_precision);
                    } catch (RoundingNecessaryException) {
                        SalesAccess::fail('Return quantity exceeds the original unit precision.', 'lines');
                    }$credit = InventoryDecimal::money((string) InventoryDecimal::of((string) $line->net)->multipliedBy($cumulative)->dividedBy((string) $line->quantity, 2, RoundingMode::HALF_UP)->minus((string) $line->returned_credit));
                    $serials = [];
                    $ids = array_map('intval', $input['serial_ids'] ?? []);
                    if ($line->product_type === 'serial') {
                        if (! InventoryDecimal::of($quantity)->isEqualTo(count($ids)) || count(array_unique($ids)) !== count($ids)) {
                            SalesAccess::fail('Choose exact distinct originally sold serials.', 'lines');
                        }$sold = collect($line->serials)->keyBy('id');
                        $used = SalesReturnLine::where('company_id', $sale->company_id)->where('sale_line_id', $line->id)->get(['serials'])->flatMap(fn ($r) => array_column($r->serials, 'id'))->all();
                        foreach ($ids as $id) {
                            if (! $sold->has($id) || in_array($id, $used, true)) {
                                SalesAccess::fail('A serial was not sold on this line or has already been returned.', 'lines');
                            }$serials[] = $sold[$id];
                        }
                    } elseif ($ids !== []) {
                        SalesAccess::fail('Only serial products accept serial identities.', 'lines');
                    }$restock = $input['disposition'] === 'restock' && $line->product_type !== 'service';
                    $value = '0.00000000';
                    if ($restock) {
                        $value = $line->product_type === 'serial' ? SalesAccess::sum(array_column($serials, 'cost'), 8) : InventoryDecimal::value((string) InventoryDecimal::of((string) $line->issue_value)->multipliedBy(InventoryDecimal::of((string) $line->restocked_quantity)->plus($quantity))->dividedBy((string) $line->quantity, 8, RoundingMode::HALF_UP)->minus((string) $line->restocked_value));
                    }$lines[] = ['sale_line_id' => $line->id, 'quantity' => $quantity, 'credit' => $credit, 'restock_value' => $value, 'disposition' => $restock ? 'restock' : 'no_restock', 'serials' => $serials];
                }
                $return = SalesReturn::create([...$identity, 'branch_id' => $sale->branch_id, 'sale_id' => $sale->id, 'customer_id' => $sale->customer_id, 'reference' => 'RET-'.Str::upper((string) Str::ulid()), 'currency' => $sale->currency, 'state' => 'draft', 'reason' => $data['reason'], 'total' => SalesAccess::sum(array_column($lines, 'credit')), 'receivable_applied' => '0.00', 'refundable_amount' => '0.00', 'refunded_amount' => '0.00', ...$this->access->actor($actor)]);
                foreach ($lines as $line) {
                    $return->lines()->create(['company_id' => $sale->company_id, ...$line]);
                }$this->inventory->saleReturn($actor, $return);
                $this->finance->applyReturnCredit($actor, $return);
                foreach ($lines as $input) {
                    $line = $sale->lines()->findOrFail($input['sale_line_id']);
                    $line->update(['returned_quantity' => InventoryDecimal::quantity((string) InventoryDecimal::of((string) $line->returned_quantity)->plus($input['quantity'])), 'returned_credit' => InventoryDecimal::money((string) InventoryDecimal::of((string) $line->returned_credit)->plus($input['credit'])), 'restocked_quantity' => InventoryDecimal::quantity((string) InventoryDecimal::of((string) $line->restocked_quantity)->plus($input['disposition'] === 'restock' ? $input['quantity'] : '0')), 'restocked_value' => InventoryDecimal::value((string) InventoryDecimal::of((string) $line->restocked_value)->plus($input['restock_value']))]);
                }$return->update(['state' => 'posted', 'posted_at' => now()]);
                $this->access->audit($actor, 'return.posted', $return, $data['reason']);

                return $return->fresh();
            });
        });
    }
}
