<?php

use App\InventoryDecimal as Decimal;
use Illuminate\Support\Facades\DB;

test('persisted disposable MVP owner journeys reconcile without stock for labour-only repairs', function () {
    if (getenv('MVP_BROWSER_RECONCILE') !== '1') {
        $this->markTestSkipped('Explicit read-only browser reconciliation only.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'mvp_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing application database.');
    }
    expect(DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port")->name)->toBe('mvp_browser');
    DB::beginTransaction();
    DB::statement('SET TRANSACTION READ ONLY');
    try {
        $report = ['balances' => [], 'sales' => [], 'jobs' => []];
        foreach (DB::table('inventory_balances')->get() as $balance) {
            $movements = DB::table('stock_movements')->where(['company_id' => $balance->company_id, 'product_id' => $balance->product_id, 'location_id' => $balance->location_id]);
            expect(Decimal::quantity((string) (clone $movements)->sum('quantity_delta')))->toBe(Decimal::quantity($balance->quantity));
            expect(Decimal::value((string) (clone $movements)->sum('value_delta')))->toBe(Decimal::value($balance->value));
            $report['balances'][] = ['company' => $balance->company_id, 'quantity' => $balance->quantity, 'value' => $balance->value];
        }
        foreach (DB::table('sales_invoices')->get() as $sale) {
            expect(Decimal::money((string) DB::table('sales_lines')->where('sale_id', $sale->id)->sum('net')))->toBe(Decimal::money($sale->total));
            $allocated = DB::table('customer_allocations')->where('sale_id', $sale->id)->selectRaw('COALESCE(SUM(amount-reversed_amount),0) AS value')->value('value');
            expect(Decimal::money((string) $allocated))->toBe(Decimal::money($sale->collected_amount));
            expect(Decimal::money((string) Decimal::of($sale->collected_amount)->plus($sale->credited_amount)->plus($sale->outstanding)))->toBe(Decimal::money($sale->total));
            $report['sales'][] = ['company' => $sale->company_id, 'total' => $sale->total, 'collected' => $sale->collected_amount, 'outstanding' => $sale->outstanding];
        }
        foreach (DB::table('customer_collections')->get() as $collection) {
            expect(Decimal::money((string) Decimal::of($collection->allocated_amount)->plus($collection->unallocated_amount)->plus($collection->earmarked_amount)->plus($collection->refunded_amount)->plus($collection->reversed_amount)))->toBe(Decimal::money($collection->amount));
        }
        $job = DB::table('service_jobs')->sole();
        expect($job->status)->toBe('Delivered');
        expect(DB::table('stock_movements')->where('company_id', $job->company_id)->count())->toBe(0);
        expect(DB::table('register_sessions')->where('company_id', $job->company_id)->count())->toBe(0);
        expect(DB::table('service_reservations')->where('job_id', $job->id)->count())->toBe(0);
        expect(DB::table('sales_invoices')->where('service_job_id', $job->id)->count())->toBe(1);
        $report['jobs'][] = ['id' => $job->id, 'status' => $job->status, 'stock_movements' => 0, 'cash_sessions' => 0];
        expect(DB::table('sales_invoices')->count())->toBe(3);
        $line = DB::table('purchase_order_lines')->sole();
        expect($line->received_quantity)->toBe('1.000000');
        expect(DB::table('supplier_bills')->count())->toBe(0);
        expect(DB::table('supplier_payments')->count())->toBe(0);
        $report['purchasing'] = ['ordered' => $line->quantity, 'received' => $line->received_quantity, 'bills' => 0, 'payments' => 0];
        $invited = DB::table('users')->where('email', 'mvp-invited@example.test')->sole();
        expect((bool) $invited->is_platform_admin)->toBeFalse();
        expect(DB::table('memberships')->where('user_id', $invited->id)->count())->toBe(1);
        expect(DB::table('invitations')->where('email', $invited->email)->value('accepted_at'))->not->toBeNull();
        file_put_contents(storage_path('app/mvp-verification/browser-reconciliation.json'), json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    } finally {
        DB::rollBack();
    }
});
