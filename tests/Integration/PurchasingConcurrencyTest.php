<?php

use App\CompanyContext;
use App\InventoryService;
use App\Models\Branch;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ReceiptPortion;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierAllocation;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\PermissionCatalog;
use App\PurchasingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

beforeEach(function () {
    if (getenv('PHASE3_POSTGRES_TEST') !== '1') {
        $this->markTestSkipped('Requires explicitly provisioned disposable PostgreSQL.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase3_concurrency' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing purchasing integration setup outside phase3_concurrency at port 55439.');
    }
    $actual = DB::selectOne("SELECT current_database() AS name, current_setting('port') AS port");
    expect($actual->name)->toBe('phase3_concurrency');
    expect((int) $actual->port)->toBe(55439);
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});
function purchasingConcurrencyFixture(): array
{
    $c = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($c);
    $u = User::factory()->create();
    $member = Membership::factory()->for($c)->for($u)->create();
    $branch = Branch::factory()->for($c)->create();
    $loc = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    $p = Product::factory()->for($c)->create();
    $sup = Supplier::factory()->create(['company_id' => $c->id]);
    setPermissionsTeamId($c->id);
    $u->assignRole(Role::where('company_id', $c->id)->where('name', 'Owner')->sole());
    $context = app(CompanyContext::class);
    $context->company = $c;
    $context->membership = $member;
    $service = app(PurchasingService::class);
    $order = $service->order($u, ['request_key' => Str::uuid()->toString(), 'supplier_id' => $sup->id, 'location_id' => $loc->id, 'reference' => 'PO-'.Str::ulid(), 'order_date' => now()->toDateString(), 'lines' => [['product_id' => $p->id, 'quantity' => '10', 'unit_cost' => '2']]], null);
    $service->orderAction($u, $order->id, 'confirm', null);

    return [$c, $u, $loc, $p, $sup, $order];
}
function purchasingReceiptDraft(User $u, PurchaseOrder $order, string $qty): StockDocument
{
    return app(PurchasingService::class)->receipt($u, $order->id, ['request_key' => Str::uuid()->toString(), 'effective_date' => now()->toDateString(), 'reason' => 'Independent concurrency fixture', 'lines' => [['purchase_order_line_id' => $order->lines()->sole()->id, 'quantity' => $qty, 'unit_cost' => '2', 'serials' => []]]]);
}
function purchasingBillDraft(User $u, ReceiptPortion $portion, string $qty): SupplierBill
{
    return app(PurchasingService::class)->bill($u, ['request_key' => Str::uuid()->toString(), 'purchase_order_id' => $portion->purchase_order_id, 'reference' => 'BILL-'.Str::ulid(), 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'lines' => [['receipt_portion_id' => $portion->id, 'quantity' => $qty, 'unit_cost' => '2']]]);
}
function purchasingContend(Company $company, User $user, array $inputs, Product $product, bool $companyLock = true): array
{
    $directory = storage_path('framework/testing/purchasing-contention-'.Str::uuid());
    mkdir($directory, 0700, true);
    $environment = [
        'PHASE3_POSTGRES_TEST' => '1', 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55439',
        'DB_DATABASE' => 'phase3_concurrency', 'DB_USERNAME' => config('database.connections.pgsql.username'), 'DB_PASSWORD' => '', 'DB_URL' => '',
        'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'APP_CONFIG_CACHE' => $directory.'/absent-config.php',
    ];
    config(['database.connections.stock_observer' => config('database.connections.pgsql')]);
    DB::purge('stock_observer');
    $processes = [];
    DB::beginTransaction();
    if ($companyLock) {
        Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
    } else {
        Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
    }
    try {
        foreach ($inputs as $index => $input) {
            file_put_contents($directory.'/'.$index.'.json', json_encode(['company_id' => $company->id, 'user_id' => $user->id, ...$input], JSON_THROW_ON_ERROR));
            $process = new Process([PHP_BINARY, base_path('tests/Support/purchasing-worker.php'), $directory.'/'.$index.'.json', $directory.'/'.$index.'.ready'], base_path(), $environment);
            $process->setTimeout(20)->start();
            $processes[] = $process;
        }
        $until = microtime(true) + 8;
        $blocked = [];
        do {
            $pids = [];
            foreach ($inputs as $index => $input) {
                if (file_exists($directory.'/'.$index.'.ready')) {
                    $pids[] = json_decode(file_get_contents($directory.'/'.$index.'.ready'), true)['pid'];
                }
            }
            if (count($pids) === 2) {
                $blocked = DB::connection('stock_observer')->select('SELECT pid, query FROM pg_stat_activity WHERE pid IN (?, ?) AND wait_event_type = ?', [$pids[0], $pids[1], 'Lock']);
            }
            if (count($blocked) === 2) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $until);
        expect(count($blocked))->toBe(2, 'Both independent PostgreSQL sessions must visibly wait on the held stock lock.');
        expect($blocked[0]->pid)->not->toBe($blocked[1]->pid);
        foreach ($blocked as $activity) {
            expect($activity->query)->toContain($companyLock ? 'companies' : 'products');
        }
        DB::commit();
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            expect($process->getExitCode())->toBe(0, $process->getErrorOutput().' '.$process->getOutput());
            $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        return $results;
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        DB::disconnect('stock_observer');
        foreach (glob($directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
}

test('concurrent purchase receipts contend and cannot exceed the remaining order', function () {
    [$c,$u,$loc,$product,$supplier,$order] = purchasingConcurrencyFixture();
    $a = purchasingReceiptDraft($u, $order, '7');
    $b = purchasingReceiptDraft($u, $order, '7');
    $results = purchasingContend($c, $u, [['operation' => 'receipt.post', 'id' => $a->id], ['operation' => 'receipt.post', 'id' => $b->id]], $product);
    $counts = array_count_values(array_column($results, 'status'));
    expect($counts['ok'])->toBe(1);
    expect($counts['rejected'])->toBe(1);
    expect($order->lines()->sole()->received_quantity)->toBe('7.000000');
    $balance = InventoryBalance::where('product_id', $product->id)->sole();
    expect($balance->quantity)->toBe('7.000000');
    expect($balance->value)->toBe('14.00000000');
    expect(StockMovement::where('product_id', $product->id)->count())->toBe(1);
});

test('concurrent partial bills contend and cannot overbill a received portion', function () {
    [$c,$u,$loc,$product,$supplier,$order] = purchasingConcurrencyFixture();
    $receipt = purchasingReceiptDraft($u, $order, '10');
    app(InventoryService::class)->post($u, $receipt->id);
    $portion = ReceiptPortion::where('document_id', $receipt->id)->sole();
    $a = purchasingBillDraft($u, $portion, '7');
    $b = purchasingBillDraft($u, $portion, '7');
    $results = purchasingContend($c, $u, [['operation' => 'bill.post', 'id' => $a->id], ['operation' => 'bill.post', 'id' => $b->id]], $product);
    $counts = array_count_values(array_column($results, 'status'));
    expect($counts['ok'])->toBe(1);
    expect($counts['rejected'])->toBe(1);
    expect(SupplierBill::where('purchase_order_id', $order->id)->where('state', 'posted')->count())->toBe(1);
    expect(StockMovement::where('product_id', $product->id)->count())->toBe(1);
});

test('competing payments cannot allocate beyond one bill outstanding', function () {
    [$c,$u,$loc,$product,$supplier,$order] = purchasingConcurrencyFixture();
    $receipt = purchasingReceiptDraft($u, $order, '10');
    app(InventoryService::class)->post($u, $receipt->id);
    $bill = purchasingBillDraft($u, ReceiptPortion::where('document_id', $receipt->id)->sole(), '10');
    app(PurchasingService::class)->billAction($u, $bill->id, 'post', null);
    $inputs = [];
    foreach (range(1, 2) as $n) {
        $payment = SupplierPayment::factory()->create(['company_id' => $c->id, 'supplier_id' => $supplier->id, 'branch_id' => $loc->branch_id, 'state' => 'posted', 'amount' => '15.00']);
        $inputs[] = ['operation' => 'allocate', 'id' => $payment->id, 'data' => ['request_key' => Str::uuid()->toString(), 'supplier_bill_id' => $bill->id, 'amount' => '15.00']];
    }
    $results = purchasingContend($c, $u, $inputs, $product);
    $counts = array_count_values(array_column($results, 'status'));
    expect($counts['ok'])->toBe(1);
    expect($counts['rejected'])->toBe(1);
    expect(SupplierAllocation::where('supplier_bill_id', $bill->id)->count())->toBe(1);
    expect(app(PurchasingService::class)->allocated('supplier_bill_id', $bill->id))->toBe('15.00');
});

test('one supplier payment cannot be concurrently overallocated to two bills', function () {
    [$c,$u,$loc,$product,$supplier,$order] = purchasingConcurrencyFixture();
    $receipt = purchasingReceiptDraft($u, $order, '10');
    app(InventoryService::class)->post($u, $receipt->id);
    $portion = ReceiptPortion::where('document_id', $receipt->id)->sole();
    $payment = SupplierPayment::factory()->create(['company_id' => $c->id, 'supplier_id' => $supplier->id, 'branch_id' => $loc->branch_id, 'state' => 'posted', 'amount' => '15.00']);
    $inputs = [];
    foreach (range(1, 2) as $n) {
        $bill = purchasingBillDraft($u, $portion, '5');
        app(PurchasingService::class)->billAction($u, $bill->id, 'post', null);
        $inputs[] = ['operation' => 'allocate', 'id' => $payment->id, 'data' => ['request_key' => Str::uuid()->toString(), 'supplier_bill_id' => $bill->id, 'amount' => '10.00']];
    }
    $results = purchasingContend($c, $u, $inputs, $product);
    $counts = array_count_values(array_column($results, 'status'));
    expect($counts['ok'])->toBe(1);
    expect($counts['rejected'])->toBe(1);
    expect(app(PurchasingService::class)->allocated('supplier_payment_id', $payment->id))->toBe('10.00');
});

test('duplicate purchasing submissions contend and return one payment identity', function () {
    [$c,$u,$loc,$product,$supplier,$order] = purchasingConcurrencyFixture();
    $data = ['request_key' => Str::uuid()->toString(), 'supplier_id' => $supplier->id, 'branch_id' => $loc->branch_id, 'payment_date' => now()->toDateString(), 'amount' => '100.00', 'method' => 'bank', 'reference' => 'Duplicate test', 'notes' => 'Manual fixture'];
    $input = ['operation' => 'payment.create', 'data' => $data];
    $results = purchasingContend($c, $u, [$input, $input], $product);
    expect($results[0]['status'])->toBe('ok');
    expect($results[1]['status'])->toBe('ok');
    expect($results[0]['id'])->toBe($results[1]['id']);
    expect(SupplierPayment::where('request_key', $data['request_key'])->count())->toBe(1);
});
