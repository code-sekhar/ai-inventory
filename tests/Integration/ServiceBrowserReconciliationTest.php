<?php

use App\InventoryDecimal as Decimal;
use Illuminate\Support\Facades\DB;

function serviceFixtureSum(string $table, string $column, array $where = []): string
{
    return (string) DB::table($table)->where($where)->sum($column);
}

test('persisted disposable repair stock deposits invoices and registers reconcile', function () {
    if (getenv('PHASE5_BROWSER_RECONCILE') !== '1') {
        $this->markTestSkipped('Explicit read-only disposable browser reconciliation only.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase5_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing reconciliation outside phase5_browser:55439.');
    }
    $server = DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port");
    expect($server->name)->toBe('phase5_browser');
    expect((int) $server->port)->toBe(55439);
    DB::beginTransaction();
    DB::statement('SET TRANSACTION READ ONLY');
    try {
        $report = ['database' => $server->name, 'balances' => [], 'jobs' => [], 'invoices' => [], 'collections' => [], 'registers' => []];
        foreach (DB::table('inventory_balances')->get() as $balance) {
            $where = ['company_id' => $balance->company_id, 'product_id' => $balance->product_id, 'location_id' => $balance->location_id];
            expect(Decimal::quantity(serviceFixtureSum('stock_movements', 'quantity_delta', $where)))->toBe(Decimal::quantity($balance->quantity));
            expect(Decimal::value(serviceFixtureSum('stock_movements', 'value_delta', $where)))->toBe(Decimal::value($balance->value));
            $reserved = (string) DB::table('service_reservations')->where($where)->where('state', 'active')->sum('remaining');
            expect(Decimal::of($reserved)->isLessThanOrEqualTo($balance->quantity))->toBeTrue();
            if (DB::table('products')->where('id', $balance->product_id)->value('type') === 'serial') {
                $serials = DB::table('product_serials')->where($where)->where('state', 'in_stock');
                expect(Decimal::quantity((string) $serials->count()))->toBe(Decimal::quantity($balance->quantity));
                expect(Decimal::value((string) (clone $serials)->sum('receipt_cost')))->toBe(Decimal::value($balance->value));
            }
            $report['balances'][] = ['product' => $balance->product_id, 'on_hand' => $balance->quantity, 'value' => $balance->value, 'reserved' => Decimal::quantity($reserved), 'available' => Decimal::quantity((string) Decimal::of($balance->quantity)->minus($reserved))];
        }
        foreach (DB::table('service_reservations')->where('state', 'active')->whereNotNull('serial_id')->get() as $reservation) {
            expect(DB::table('product_serials')->where('id', $reservation->serial_id)->value('state'))->toBe('in_stock');
            expect(DB::table('service_reservations')->where('serial_id', $reservation->serial_id)->where('state', 'active')->count())->toBe(1);
        }
        foreach (DB::table('service_consumptions')->get() as $consumption) {
            $issue = DB::table('stock_document_lines')->where('document_id', $consumption->document_id)->sole();
            expect(Decimal::value((string) Decimal::of($issue->value_change)->negated()))->toBe(Decimal::value($consumption->value));
            expect(Decimal::quantity(serviceFixtureSum('service_part_returns', 'quantity', ['consumption_id' => $consumption->id])))->toBe(Decimal::quantity($consumption->returned_quantity));
            expect(Decimal::value(serviceFixtureSum('service_part_returns', 'value', ['consumption_id' => $consumption->id])))->toBe(Decimal::value($consumption->returned_value));
            foreach (DB::table('service_part_returns')->where('consumption_id', $consumption->id)->get() as $return) {
                $document = DB::table('stock_documents')->where('service_part_return_id', $return->id)->sole();
                expect(Decimal::value(serviceFixtureSum('stock_document_lines', 'value_change', ['document_id' => $document->id])))->toBe(Decimal::value($return->value));
            }
        }
        foreach (DB::table('sales_invoices')->get() as $invoice) {
            $allocated = (string) DB::table('customer_allocations')->where('sale_id', $invoice->id)->selectRaw('COALESCE(SUM(amount-reversed_amount),0) AS amount')->value('amount');
            expect(Decimal::money($allocated))->toBe(Decimal::money($invoice->collected_amount));
            expect(Decimal::money((string) Decimal::of($invoice->collected_amount)->plus($invoice->credited_amount)->plus($invoice->outstanding)))->toBe(Decimal::money($invoice->total));
            expect(Decimal::money(serviceFixtureSum('sales_lines', 'net', ['sale_id' => $invoice->id])))->toBe(Decimal::money($invoice->total));
            if ($invoice->service_job_id) {
                foreach (DB::table('sales_lines')->where('sale_id', $invoice->id)->get() as $line) {
                    expect(DB::table('stock_document_lines')->where('sale_line_id', $line->id)->exists())->toBeFalse();
                    $ids = json_decode($line->service_consumption_ids ?? '[]', true, 512, JSON_THROW_ON_ERROR);
                    $consumptions = DB::table('service_consumptions')->whereIn('id', $ids)->get();
                    $value = Decimal::of('0');
                    $quantity = Decimal::of('0');
                    foreach ($consumptions as $consumption) {
                        $value = $value->plus($consumption->value)->minus($consumption->returned_value);
                        $quantity = $quantity->plus($consumption->quantity)->minus($consumption->returned_quantity);
                    }
                    expect(Decimal::value((string) $value))->toBe(Decimal::value($line->issue_value));
                    if ($line->product_type !== 'service') {
                        expect(Decimal::quantity((string) $quantity))->toBe(Decimal::quantity($line->quantity));
                    }
                }
            }
            $report['invoices'][] = ['id' => $invoice->id, 'total' => $invoice->total, 'collected' => $allocated, 'outstanding' => $invoice->outstanding];
        }
        foreach (DB::table('service_deposits')->get() as $deposit) {
            expect(Decimal::money((string) Decimal::of($deposit->remaining)->plus($deposit->allocated)->plus($deposit->released)))->toBe(Decimal::money($deposit->amount));
            expect(Decimal::money(serviceFixtureSum('customer_allocations', 'amount', ['service_deposit_id' => $deposit->id])))->toBe(Decimal::money($deposit->allocated));
        }
        foreach (DB::table('customer_collections')->get() as $collection) {
            $allocated = (string) DB::table('customer_allocations')->where('collection_id', $collection->id)->selectRaw('COALESCE(SUM(amount-reversed_amount),0) AS amount')->value('amount');
            expect(Decimal::money($allocated))->toBe(Decimal::money($collection->allocated_amount));
            expect(Decimal::money(serviceFixtureSum('service_deposits', 'remaining', ['collection_id' => $collection->id])))->toBe(Decimal::money($collection->earmarked_amount));
            expect(Decimal::money(serviceFixtureSum('refund_fundings', 'amount', ['collection_id' => $collection->id])))->toBe(Decimal::money($collection->refunded_amount));
            expect(Decimal::money((string) Decimal::of($allocated)->plus($collection->earmarked_amount)->plus($collection->refunded_amount)->plus($collection->unallocated_amount)->plus($collection->reversed_amount)))->toBe(Decimal::money($collection->amount));
            $report['collections'][] = ['id' => $collection->id, 'amount' => $collection->amount, 'allocated' => $allocated, 'earmarked' => $collection->earmarked_amount, 'unallocated' => $collection->unallocated_amount, 'refunded' => $collection->refunded_amount];
        }
        foreach (DB::table('service_jobs')->whereIn('status', ['Delivered', 'Cancelled'])->get() as $job) {
            expect(DB::table('service_reservations')->where('job_id', $job->id)->where('state', 'active')->exists())->toBeFalse();
            expect(Decimal::money(serviceFixtureSum('service_deposits', 'remaining', ['job_id' => $job->id])))->toBe('0.00');
            if ($job->status === 'Cancelled') {
                expect(DB::table('sales_invoices')->where('service_job_id', $job->id)->exists())->toBeFalse();
                expect(DB::table('service_consumptions')->where('job_id', $job->id)->whereColumn('quantity', '!=', 'returned_quantity')->exists())->toBeFalse();
            }
            $report['jobs'][] = ['id' => $job->id, 'status' => $job->status, 'parent_id' => $job->parent_id];
        }
        foreach (DB::table('register_sessions')->get() as $session) {
            $expected = Decimal::money((string) Decimal::of($session->opening_float)->plus(serviceFixtureSum('cash_entries', 'amount', ['session_id' => $session->id])));
            expect($expected)->toBe(Decimal::money($session->expected_cash));
            $report['registers'][] = ['id' => $session->id, 'opening' => $session->opening_float, 'expected' => $expected];
        }
        expect(DB::table('service_jobs')->where('status', 'Delivered')->count())->toBe(1);
        expect(DB::table('service_jobs')->where('status', 'Cancelled')->count())->toBeGreaterThanOrEqual(1);
        expect(DB::table('sales_invoices')->count())->toBe(1);
        expect(DB::table('inventory_balances')->where('product_id', 1)->value('quantity'))->toBe('8.000000');
        expect(DB::table('inventory_balances')->where('product_id', 1)->value('value'))->toBe('24.00000000');
        expect(DB::table('register_sessions')->value('expected_cash'))->toBe('140.00');
        file_put_contents(storage_path('app/phase5-verification/browser-reconciliation.json'), json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    } finally {
        DB::rollBack();
    }
});
