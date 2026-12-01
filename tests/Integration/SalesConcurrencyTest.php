<?php

use App\CompanyContext;
use App\InventoryService;
use App\Models\Branch;
use App\Models\CashEntry;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\User;
use App\PermissionCatalog;
use App\RegisterService;
use App\SalesFinanceService;
use App\SalesService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

beforeEach(function () {
    if (getenv('PHASE4_POSTGRES_TEST') !== '1') {
        $this->markTestSkipped('Requires dedicated PostgreSQL phase4_concurrency.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase4_concurrency' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing non-disposable sales database.');
    }
    $actual = DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port");
    expect($actual->name)->toBe('phase4_concurrency');
    expect((int) $actual->port)->toBe(55439);
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});
function salesConcurrentFixture(bool $serial = false): array
{
    $c = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($c);
    $u = User::factory()->create();
    $m = Membership::factory()->for($c)->for($u)->create();
    $branch = Branch::factory()->for($c)->create();
    $loc = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    $p = Product::factory()->for($c)->create(['selling_price' => '10']);
    if ($serial) {
        $p->unit->update(['quantity_precision' => 0]);
        $p->update(['type' => 'serial']);
    }setPermissionsTeamId($c->id);
    $u->assignRole(Role::where('company_id', $c->id)->where('name', 'Owner')->sole());
    $context = app(CompanyContext::class);
    $context->company = $c;
    $context->membership = $m;
    $doc = app(InventoryService::class)->draft($u, ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Concurrency fixture', 'lines' => [['product_id' => $p->id, 'quantity' => '1', 'unit_cost' => $serial ? null : '2', 'serials' => $serial ? [['number' => 'CON-'.Str::ulid(), 'cost' => '3.12345678']] : []]]]);
    app(InventoryService::class)->post($u, $doc->id);

    return [$c, $u, $loc, $p];
}
function concurrentCheckout(StockLocation $loc, Product $p, array $changes = []): array
{
    return ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'lines' => [['product_id' => $p->id, 'quantity' => '1', 'unit_price' => '10', 'line_discount' => '0', 'serial_ids' => $p->type === 'serial' ? ProductSerial::where('product_id', $p->id)->pluck('id')->all() : []]], 'payments' => [['method' => 'upi', 'amount' => '10']], ...$changes];
}
function concurrentRegister(Company $c, User $u, StockLocation $loc): RegisterSession
{
    $reg = CashRegister::factory()->create(['company_id' => $c->id, 'branch_id' => $loc->branch_id]);

    return app(RegisterService::class)->open($u, ['request_key' => Str::uuid()->toString(), 'register_id' => $reg->id, 'opening_float' => '100']);
}
function salesContend(Company $company, User $user, array $inputs, Product $product, bool $companyLock = true): array
{
    $directory = storage_path('framework/testing/sales-contention-'.Str::uuid());
    mkdir($directory, 0700, true);
    $environment = [
        'PHASE4_POSTGRES_TEST' => '1', 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55439',
        'DB_DATABASE' => 'phase4_concurrency', 'DB_USERNAME' => config('database.connections.pgsql.username'), 'DB_PASSWORD' => '', 'DB_URL' => '',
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
            $process = new Process([PHP_BINARY, base_path('tests/Support/sales-worker.php'), $directory.'/'.$index.'.json', $directory.'/'.$index.'.ready'], base_path(), $environment);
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
test('independent checkouts contend for the last ordinary unit without overselling', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $results = salesContend($c, $u, [['operation' => 'checkout', 'data' => concurrentCheckout($loc, $p)], ['operation' => 'checkout', 'data' => concurrentCheckout($loc, $p)]], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(InventoryBalance::where('product_id', $p->id)->sole()->quantity)->toBe('0.000000');
    expect(SalesInvoice::where('company_id', $c->id)->count())->toBe(1);
});
test('independent checkouts cannot sell one serial twice', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture(true);
    $results = salesContend($c, $u, [['operation' => 'checkout', 'data' => concurrentCheckout($loc, $p)], ['operation' => 'checkout', 'data' => concurrentCheckout($loc, $p)]], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(ProductSerial::where('product_id', $p->id)->sole()->state)->toBe('sold');
});
test('identical concurrent checkout requests return one immutable invoice and collection', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $data = concurrentCheckout($loc, $p);
    $results = salesContend($c, $u, [['operation' => 'checkout', 'data' => $data], ['operation' => 'checkout', 'data' => $data]], $p);
    expect(array_column($results, 'status'))->toBe(['ok', 'ok']);
    expect($results[0]['id'])->toBe($results[1]['id']);
    expect(CustomerCollection::where('company_id', $c->id)->count())->toBe(1);
    expect(StockDocument::where('company_id', $c->id)->where('kind', 'sale')->count())->toBe(1);
});
test('independent returns cannot exceed remaining original sale quantity', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $sale = app(SalesService::class)->checkout($u, concurrentCheckout($loc, $p));
    $line = $sale->lines()->sole();
    $data = ['reason' => 'Concurrent return', 'lines' => [['sale_line_id' => $line->id, 'quantity' => '1', 'disposition' => 'restock', 'serial_ids' => []]]];
    $results = salesContend($c, $u, [['operation' => 'return', 'id' => $sale->id, 'data' => ['request_key' => Str::uuid()->toString(), ...$data]], ['operation' => 'return', 'id' => $sale->id, 'data' => ['request_key' => Str::uuid()->toString(), ...$data]]], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect($line->fresh()->returned_quantity)->toBe('1.000000');
    expect(InventoryBalance::where('product_id', $p->id)->sole()->quantity)->toBe('1.000000');
});
test('independent collection allocations cannot spend the same advance twice', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $customer = Customer::factory()->create(['company_id' => $c->id]);
    $sale = app(SalesService::class)->checkout($u, concurrentCheckout($loc, $p, ['customer_id' => $customer->id, 'payments' => []]));
    $collection = app(SalesFinanceService::class)->collect($u, ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'branch_id' => $loc->branch_id, 'method' => 'upi', 'amount' => '10', 'reference' => 'Advance']);
    $data = ['sale_id' => $sale->id, 'amount' => '10'];
    $results = salesContend($c, $u, [['operation' => 'allocate', 'id' => $collection->id, 'data' => ['request_key' => Str::uuid()->toString(), ...$data]], ['operation' => 'allocate', 'id' => $collection->id, 'data' => ['request_key' => Str::uuid()->toString(), ...$data]]], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect($collection->fresh()->allocated_amount)->toBe('10.00');
    expect($sale->fresh()->outstanding)->toBe('0.00');
});
test('independent refunds cannot consume one supplier-free customer advance twice', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $customer = Customer::factory()->create(['company_id' => $c->id]);
    $collection = app(SalesFinanceService::class)->collect($u, ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'branch_id' => $loc->branch_id, 'method' => 'upi', 'amount' => '10', 'reference' => 'Advance']);
    $data = ['customer_id' => $customer->id, 'branch_id' => $loc->branch_id, 'method' => 'upi', 'amount' => '10', 'reference' => 'Refund advance', 'reason' => 'Cancelled order'];
    $results = salesContend($c, $u, [['operation' => 'refund', 'data' => ['request_key' => Str::uuid()->toString(), ...$data]], ['operation' => 'refund', 'data' => ['request_key' => Str::uuid()->toString(), ...$data]]], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect($collection->fresh()->refunded_amount)->toBe('10.00');
});
test('concurrent session opening creates exactly one open register session', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $reg = CashRegister::factory()->create(['company_id' => $c->id, 'branch_id' => $loc->branch_id]);
    $results = salesContend($c, $u, [['operation' => 'open', 'data' => ['request_key' => Str::uuid()->toString(), 'register_id' => $reg->id, 'opening_float' => '10']], ['operation' => 'open', 'data' => ['request_key' => Str::uuid()->toString(), 'register_id' => $reg->id, 'opening_float' => '10']]], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(RegisterSession::where('register_id', $reg->id)->where('state', 'open')->count())->toBe(1);
});
test('register closing racing with cash checkout never orphans cash or changes a closed snapshot', function () {
    [$c,$u,$loc,$p] = salesConcurrentFixture();
    $session = concurrentRegister($c, $u, $loc);
    $results = salesContend($c, $u, [['operation' => 'checkout', 'data' => concurrentCheckout($loc, $p, ['payments' => [['method' => 'cash', 'amount' => '10', 'session_id' => $session->id]]])], ['operation' => 'close', 'id' => $session->id, 'data' => ['closing_count' => '100', 'reason' => 'Concurrent close count']]], $p);
    expect($results[1]['status'])->toBe('ok');
    $session = $session->fresh();
    expect($session->state)->toBe('closed');
    $count = CustomerCollection::where('company_id', $c->id)->count();
    expect($session->expected_cash)->toBe($count ? '110.00' : '100.00');
    expect(CashEntry::where('session_id',$session->id)->count())->toBe($count);
    expect(SalesInvoice::where('company_id',$c->id)->count())->toBe($count);
});
