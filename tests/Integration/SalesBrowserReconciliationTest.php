<?php

use App\InventoryDecimal as Decimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

function fixtureSum(string $table, string $column, array $where = []): string
{
    return (string) (DB::table($table)->where($where)->sum($column) ?? '0');
}

test('persisted disposable browser inventory sales cash and purchasing histories reconcile exactly', function () {
    if (getenv('PHASE4_BROWSER_RECONCILE') !== '1') {
        $this->markTestSkipped('Explicit read-only disposable browser reconciliation only.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase4_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing reconciliation outside phase4_browser:55439.');
    }
    $server = DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port");
    expect($server->name)->toBe('phase4_browser');
    expect((int) $server->port)->toBe(55439);
    DB::beginTransaction();
    DB::statement('SET TRANSACTION READ ONLY');
    try {
        $report = ['database' => $server->name, 'port' => (int) $server->port, 'balances' => [], 'invoices' => [], 'registers' => [], 'purchase_orders' => []];
        foreach (DB::table('inventory_balances')->get() as $b) {
            $where = ['company_id' => $b->company_id, 'product_id' => $b->product_id, 'location_id' => $b->location_id];
            expect(Decimal::quantity(fixtureSum('stock_movements', 'quantity_delta', $where)))->toBe(Decimal::quantity($b->quantity));
            expect(Decimal::value(fixtureSum('stock_movements', 'value_delta', $where)))->toBe(Decimal::value($b->value));
            if (DB::table('products')->where('id', $b->product_id)->value('type') === 'serial') {
                $q = DB::table('product_serials')->where($where)->where('state', 'in_stock');
                expect(Decimal::quantity((string) $q->count()))->toBe(Decimal::quantity($b->quantity));
                expect(Decimal::value((string) (clone $q)->sum('receipt_cost')))->toBe(Decimal::value($b->value));
            }
            $report['balances'][] = ['product_id' => $b->product_id, 'location_id' => $b->location_id, 'quantity' => $b->quantity, 'value' => $b->value];
        }
        foreach (DB::table('sales_lines')->get() as $line) {
            $issue = DB::table('stock_document_lines')->where('sale_line_id', $line->id)->first();
            expect(Decimal::value($issue ? (string) Decimal::of($issue->value_change)->negated() : '0'))->toBe(Decimal::value($line->issue_value));
            $where = ['sale_line_id' => $line->id];
            expect(Decimal::quantity(fixtureSum('sales_return_lines', 'quantity', $where)))->toBe(Decimal::quantity($line->returned_quantity));
            expect(Decimal::money(fixtureSum('sales_return_lines', 'credit', $where)))->toBe(Decimal::money($line->returned_credit));
            expect(Decimal::value(fixtureSum('sales_return_lines', 'restock_value', $where)))->toBe(Decimal::value($line->restocked_value));
            $returned = DB::table('sales_return_lines')->where($where)->where('disposition', 'restock');
            expect(Decimal::quantity((string) (clone $returned)->sum('quantity')))->toBe(Decimal::quantity($line->restocked_quantity));
            if ($line->product_type !== 'serial') {
                $expected = Decimal::of($line->issue_value)->multipliedBy($line->restocked_quantity)->dividedBy($line->quantity, 8, RoundingMode::HALF_UP);
                expect(Decimal::value((string) $expected))->toBe(Decimal::value($line->restocked_value));
            }
            foreach (DB::table('sales_return_lines')->where($where)->get() as $returnLine) {
                $stock = DB::table('stock_document_lines')->where('sales_return_line_id', $returnLine->id)->first();
                expect(Decimal::value($stock?->value_change ?? '0'))->toBe(Decimal::value($returnLine->restock_value));
                if ($returnLine->disposition === 'no_restock' || $line->product_type === 'service') {
                    expect($stock)->toBeNull();
                }
            }
        }
        foreach (DB::table('sales_invoices')->where('state', 'posted')->get() as $sale) {
            $allocated = DB::table('customer_allocations')->where('sale_id', $sale->id)->selectRaw('COALESCE(SUM(amount-reversed_amount),0) AS value')->value('value');
            $credit = fixtureSum('sales_returns', 'total', ['sale_id' => $sale->id, 'state' => 'posted']);
            expect(Decimal::money((string) $allocated))->toBe(Decimal::money($sale->collected_amount));
            expect(Decimal::money($credit))->toBe(Decimal::money($sale->credited_amount));
            expect(Decimal::money((string) Decimal::of($sale->total)->minus((string) $allocated)->minus($credit)))->toBe(Decimal::money($sale->outstanding));
            expect(Decimal::money(fixtureSum('sales_lines', 'net', ['sale_id' => $sale->id])))->toBe(Decimal::money($sale->total));
            $snapshot = json_decode($sale->print_snapshot, true, 512, JSON_THROW_ON_ERROR);
            expect($snapshot['seller'])->toBe($sale->actor_name);
            expect($snapshot['total'])->toBe(Decimal::money($sale->total));
            $report['invoices'][] = ['id' => $sale->id, 'total' => $sale->total, 'collected' => $sale->collected_amount, 'credits' => $sale->credited_amount, 'outstanding' => $sale->outstanding];
        }
        foreach (DB::table('customer_allocations')->get() as $a) {
            expect(Decimal::money(fixtureSum('collection_allocation_reversals', 'amount', ['allocation_id' => $a->id])))->toBe(Decimal::money($a->reversed_amount));
        }
        foreach (DB::table('customer_collections')->get() as $collection) {
            $allocated = DB::table('customer_allocations')->where('collection_id', $collection->id)->selectRaw('COALESCE(SUM(amount-reversed_amount),0) AS value')->value('value');
            $refunded = fixtureSum('refund_fundings', 'amount', ['collection_id' => $collection->id]);
            expect(Decimal::money((string) $allocated))->toBe(Decimal::money($collection->allocated_amount));
            expect(Decimal::money($refunded))->toBe(Decimal::money($collection->refunded_amount));
            expect(Decimal::money((string) Decimal::of((string) $allocated)->plus($refunded)->plus($collection->unallocated_amount)->plus($collection->reversed_amount)))->toBe(Decimal::money($collection->amount));
            expect(Decimal::money((string) Decimal::of($collection->tendered)->minus($collection->amount)))->toBe(Decimal::money($collection->change_amount));
        }
        foreach (DB::table('customer_refunds')->get() as $refund) {
            expect(Decimal::money(fixtureSum('refund_fundings', 'amount', ['refund_id' => $refund->id])))->toBe(Decimal::money($refund->amount));
        }
        foreach (DB::table('sales_returns')->get() as $return) {
            expect(Decimal::money(fixtureSum('customer_refunds', 'amount', ['return_id' => $return->id])))->toBe(Decimal::money($return->refunded_amount));
        }
        foreach (DB::table('register_sessions')->get() as $session) {
            $expected = Decimal::money((string) Decimal::of($session->opening_float)->plus(fixtureSum('cash_entries', 'amount', ['session_id' => $session->id])));
            expect($expected)->toBe(Decimal::money($session->expected_cash));
            if ($session->state === 'closed') {
                expect(Decimal::money((string) Decimal::of($session->closing_count)->minus($expected)))->toBe(Decimal::money($session->variance));
                expect(DB::table('cash_entries')->where('session_id', $session->id)->where('created_at', '>', $session->closed_at)->exists())->toBeFalse();
            }
            $report['registers'][] = ['id' => $session->id, 'state' => $session->state, 'opening' => $session->opening_float, 'expected' => $expected, 'counted' => $session->closing_count, 'variance' => $session->variance];
        }
        foreach (DB::table('purchase_order_lines')->get() as $line) {
            $received = DB::table('stock_document_lines as l')->join('stock_documents as d', 'd.id', '=', 'l.document_id')->where('l.purchase_order_line_id', $line->id)->where('d.state', 'posted')->where('d.kind', 'purchase')->whereNull('d.reversed_at')->sum('l.quantity');
            expect(Decimal::quantity((string) $received))->toBe(Decimal::quantity($line->received_quantity));
        }
        foreach (DB::table('purchase_orders')->get() as $order) {
            $report['purchase_orders'][] = ['id' => $order->id, 'state' => $order->state, 'received_quantity' => Decimal::quantity(fixtureSum('purchase_order_lines', 'received_quantity', ['purchase_order_id' => $order->id]))];
        }
        expect(DB::table('supplier_bills')->where('state', 'voided')->count())->toBeGreaterThanOrEqual(2);
        expect(DB::table('supplier_allocations')->whereNull('reversed_at')->count())->toBe(0);
        file_put_contents(storage_path('app/phase4-verification/browser-reconciliation.json'),json_encode($report,JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    } finally {
        DB::rollBack();
    }
});
