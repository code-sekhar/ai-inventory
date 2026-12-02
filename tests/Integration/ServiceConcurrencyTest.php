<?php

use App\CompanyContext;
use App\InventoryDecimal;
use App\InventoryService;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\SalesInvoice;
use App\Models\ServiceConsumption;
use App\Models\ServiceDeposit;
use App\Models\ServiceJob;
use App\Models\ServiceReservation;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\PermissionCatalog;
use App\ReservationGuard;
use App\SalesFinanceService;
use App\ServiceFinance;
use App\ServiceParts;
use App\ServiceWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

beforeEach(function () {
    if (getenv('PHASE5_POSTGRES_TEST') !== '1') {
        $this->markTestSkipped('Requires dedicated phase5_concurrency PostgreSQL.');
    }if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase5_concurrency' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing non-disposable service integration setup.');
    }$actual = DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port");
    expect($actual->name)->toBe('phase5_concurrency');
    expect((int) $actual->port)->toBe(55439);
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});
function repairConcurrentFixture(bool $serial = false): array
{
    $c = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($c);
    $u = User::factory()->create();
    $m = Membership::factory()->for($c)->for($u)->create();
    $branch = Branch::factory()->for($c)->create();
    $loc = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    $customer = Customer::factory()->create(['company_id' => $c->id]);
    $part = Product::factory()->for($c)->create(['selling_price' => '20', 'low_stock_threshold' => '0']);
    $part->unit->update(['quantity_precision' => $serial ? 0 : 6]);
    if ($serial) {
        $part->update(['type' => 'serial']);
    }$labour = Product::factory()->for($c)->create(['type' => 'service', 'selling_price' => '50', 'low_stock_threshold' => '0']);
    setPermissionsTeamId($c->id);
    $u->assignRole(Role::where('company_id', $c->id)->where('name', 'Owner')->sole());
    $ctx = app(CompanyContext::class);
    $ctx->company = $c;
    $ctx->membership = $m;
    $doc = app(InventoryService::class)->draft($u, ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Service concurrency fixture', 'lines' => [['product_id' => $part->id, 'quantity' => '1', 'unit_cost' => $serial ? null : '3', 'serials' => $serial ? [['number' => 'PART-'.Str::ulid(), 'cost' => '3.12345678']] : []]]]);
    app(InventoryService::class)->post($u, $doc->id);
    $job = app(ServiceWorkflow::class)->intake($u, ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'location_id' => $loc->id, 'device_type' => 'Laptop', 'brand' => 'Customer brand', 'model' => 'Model', 'serial' => 'Own device', 'complaint' => 'No power', 'condition' => 'Used', 'accessories' => 'Charger', 'acknowledgement' => 'Customer']);
    repairConcurrentApprove($u, $job, $part, $labour);

    return [$c, $u, $loc, $part, $labour, $job];
}
function repairConcurrentAction(User $u, ServiceJob $job, string $action, array $data = []): ServiceJob
{
    $args = ['request_key' => Str::uuid()->toString(), 'version' => $job->fresh()->version, 'reason' => 'Verified '.$action, ...$data];

    return match ($action) {
        'reserve','consume','release' => app(ServiceParts::class)->action($u, $job->id, $action, $args),'invoice','deposit' => app(ServiceFinance::class)->action($u, $job->id, $action, $args),default => app(ServiceWorkflow::class)->action($u, $job->id, $action, $args)
    };
}
function repairConcurrentApprove(User $u, ServiceJob $job, Product $p, Product $labour): void
{
    repairConcurrentAction($u, $job, 'assign', ['technician_id' => $u->id]);
    repairConcurrentAction($u, $job, 'transition', ['status' => 'Diagnosing']);
    repairConcurrentAction($u, $job, 'estimate', ['lines' => [['product_id' => $p->id, 'kind' => 'part', 'quantity' => '1', 'unit_price' => '20'], ['product_id' => $labour->id, 'kind' => 'labour', 'quantity' => '1', 'unit_price' => '50']]]);
    repairConcurrentAction($u, $job, 'approval', ['estimate_id' => $job->fresh()->estimate_id, 'approved' => true, 'channel' => 'staff_recorded_in_person', 'customer_name' => 'Customer']);
}
function repairConcurrentSecond(User $u, ServiceJob $job, Product $p, Product $labour): ServiceJob
{
    $child = app(ServiceWorkflow::class)->intake($u, ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'location_id' => $job->location_id, 'device_id' => $job->device_id, 'complaint' => 'Another device visit', 'condition' => 'Used', 'accessories' => 'None', 'acknowledgement' => 'Customer']);
    repairConcurrentApprove($u, $child, $p, $labour);

    return $child;
}
function repairOperation(ServiceJob $job, string $action, array $data = []): array
{
    return ['operation' => 'service', 'id' => $job->id, 'action' => $action, 'data' => ['request_key' => Str::uuid()->toString(), 'version' => $job->fresh()->version, 'reason' => 'Concurrent '.$action, ...$data]];
}
function repairReserveData(Product $p): array
{
    return ['product_id' => $p->id, 'quantity' => '1', 'serial_ids' => $p->type === 'serial' ? ProductSerial::where('product_id', $p->id)->pluck('id')->all() : []];
}
function repairContend(Company $company, User $user, array $inputs, Product $product, bool $companyLock = true): array
{
    $directory = storage_path('framework/testing/service-contention-'.Str::uuid());
    mkdir($directory, 0700, true);
    $environment = [
        'PHASE5_POSTGRES_TEST' => '1', 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55439',
        'DB_DATABASE' => 'phase5_concurrency', 'DB_USERNAME' => config('database.connections.pgsql.username'), 'DB_PASSWORD' => '', 'DB_URL' => '',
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
            $process = new Process([PHP_BINARY, base_path('tests/Support/service-worker.php'), $directory.'/'.$index.'.json', $directory.'/'.$index.'.ready'], base_path(), $environment);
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
        file_put_contents(storage_path('app/phase5-verification/postgres-contention-observed.jsonl'), json_encode(['pids' => array_column($blocked, 'pid'), 'queries' => array_column($blocked, 'query'), 'database' => 'phase5_concurrency', 'port' => 55439], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND);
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
}test('POS sale and service reservation contend for the last physical stock', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    $sale = ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'lines' => [['product_id' => $p->id, 'quantity' => '1', 'unit_price' => '20', 'serial_ids' => []]], 'payments' => [['method' => 'upi', 'amount' => '20']]];
    $results = repairContend($c, $u, [['operation' => 'sale', 'data' => $sale], repairOperation($job, 'reserve', repairReserveData($p))], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    $b = InventoryBalance::where('product_id', $p->id)->sole();
    $reserved = app(ReservationGuard::class)->reserved($c->id, $p->id, $loc->id);
    expect(InventoryDecimal::of((string) $b->quantity)->isGreaterThanOrEqualTo($reserved))->toBeTrue();
});
test('competing job reservations cannot claim the last stock twice', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    $other = repairConcurrentSecond($u, $job, $p, $labour);
    $results = repairContend($c, $u, [repairOperation($job, 'reserve', repairReserveData($p)), repairOperation($other, 'reserve', repairReserveData($p))], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(ServiceReservation::where('company_id', $c->id)->where('state', 'active')->count())->toBe(1);
});
test('competing serial reservations have exclusive identity and observable lock contention', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture(true);
    $other = repairConcurrentSecond($u, $job, $p, $labour);
    $results = repairContend($c, $u, [repairOperation($job, 'reserve', repairReserveData($p)), repairOperation($other, 'reserve', repairReserveData($p))], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(ServiceReservation::where('company_id', $c->id)->where('state', 'active')->count())->toBe(1);
    expect(ProductSerial::where('product_id', $p->id)->sole()->state)->toBe('in_stock');
});
test('consumption racing with reservation release commits only one versioned result', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    repairConcurrentAction($u, $job, 'reserve', repairReserveData($p));
    repairConcurrentAction($u, $job, 'transition', ['status' => 'In Progress']);
    $r = ServiceReservation::where('job_id', $job->id)->sole();
    $results = repairContend($c, $u, [repairOperation($job, 'consume', ['reservation_id' => $r->id, 'quantity' => '1']), repairOperation($job, 'release', ['reservation_id' => $r->id])], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect($r->fresh()->remaining)->toBe('0.000000');
    $consumed = ServiceConsumption::where('job_id', $job->id)->count();
    expect(InventoryBalance::where('product_id', $p->id)->sole()->quantity)->toBe($consumed ? '0.000000' : '1.000000');
});
test('consumption racing with cancellation cannot issue stock on a cancelled job', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    repairConcurrentAction($u, $job, 'reserve', repairReserveData($p));
    repairConcurrentAction($u, $job, 'transition', ['status' => 'In Progress']);
    $r = ServiceReservation::where('job_id', $job->id)->sole();
    $results = repairContend($c, $u, [repairOperation($job, 'consume', ['reservation_id' => $r->id, 'quantity' => '1']), repairOperation($job, 'cancel')], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect($job->fresh()->status === 'Cancelled' && ServiceConsumption::where('job_id', $job->id)->exists())->toBeFalse();
});
test('negative adjustment racing with reservation never reduces on-hand below reserved', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    $doc = app(InventoryService::class)->draft($u, ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'kind' => 'negative', 'effective_date' => now()->toDateString(), 'reason' => 'Concurrent correction', 'lines' => [['product_id' => $p->id, 'quantity' => '1', 'unit_cost' => null, 'serials' => []]]]);
    $results = repairContend($c, $u, [['operation' => 'stock.post', 'id' => $doc->id], repairOperation($job, 'reserve', repairReserveData($p))], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(InventoryDecimal::of(InventoryBalance::where('product_id', $p->id)->sole()->quantity)->isGreaterThanOrEqualTo(app(ReservationGuard::class)->reserved($c->id, $p->id, $loc->id)))->toBeTrue();
});
test('receipt reversal racing with reservation respects the reserved physical quantity', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    $opening = StockDocument::where('company_id', $c->id)->where('kind', 'opening')->sole();
    $results = repairContend($c, $u, [['operation' => 'stock.reverse', 'id' => $opening->id, 'data' => ['request_key' => Str::uuid()->toString(), 'reason' => 'Concurrent reversal']], repairOperation($job, 'reserve', repairReserveData($p))], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(InventoryDecimal::of(InventoryBalance::where('product_id', $p->id)->sole()->quantity)->isGreaterThanOrEqualTo(app(ReservationGuard::class)->reserved($c->id, $p->id, $loc->id)))->toBeTrue();
});
test('earmark versus refund cannot spend one customer advance twice', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    $collection = app(SalesFinanceService::class)->collect($u, ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'amount' => '50', 'method' => 'upi', 'reference' => 'Advance']);
    $refund = ['operation' => 'refund', 'data' => ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'amount' => '50', 'method' => 'upi', 'reference' => 'Manual refund', 'reason' => 'Cancelled advance']];
    $results = repairContend($c, $u, [repairOperation($job, 'deposit', ['collection_id' => $collection->id, 'amount' => '50']), $refund], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    $collection = $collection->fresh();
    expect((string) InventoryDecimal::of($collection->earmarked_amount)->plus($collection->refunded_amount))->toBe('50.00');
    expect($collection->unallocated_amount)->toBe('0.00');
});
test('two jobs cannot concurrently earmark the same collection credit', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    $other = repairConcurrentSecond($u, $job, $p, $labour);
    $collection = app(SalesFinanceService::class)->collect($u, ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'amount' => '50', 'method' => 'upi', 'reference' => 'Advance']);
    $results = repairContend($c, $u, [repairOperation($job, 'deposit', ['collection_id' => $collection->id, 'amount' => '50']), repairOperation($other, 'deposit', ['collection_id' => $collection->id, 'amount' => '50'])], $p);
    expect(array_count_values(array_column($results, 'status')))->toEqual(['ok' => 1, 'rejected' => 1]);
    expect(ServiceDeposit::where('company_id', $c->id)->count())->toBe(1);
    expect($collection->fresh()->earmarked_amount)->toBe('50.00');
});
test('duplicate final service invoicing allocates deposits and records revenue only once', function () {
    [$c,$u,$loc,$p,$labour,$job] = repairConcurrentFixture();
    repairConcurrentAction($u, $job, 'reserve', repairReserveData($p));
    repairConcurrentAction($u, $job, 'transition', ['status' => 'In Progress']);
    repairConcurrentAction($u, $job, 'consume', ['reservation_id' => ServiceReservation::where('job_id', $job->id)->sole()->id, 'quantity' => '1']);
    repairConcurrentAction($u, $job, 'transition', ['status' => 'Quality Check']);
    repairConcurrentAction($u, $job, 'qc', ['checklist' => ['functional' => true, 'safety' => true, 'accessories' => true, 'cleanliness' => true]]);
    repairConcurrentAction($u,$job,'deposit',['amount' => '10', 'method' => 'upi', 'reference' => 'Job deposit']);
    $operation = repairOperation($job,'invoice');
    $results = repairContend($c,$u,[$operation, $operation],$p);
    expect(array_column($results,'status'))->toBe(['ok', 'ok']);
    expect(SalesInvoice::where('company_id',$c->id)->count())->toBe(1);
    expect(StockMovement::where('company_id',$c->id)->count())->toBe(2);
    expect(ServiceDeposit::where('job_id',$job->id)->sole()->allocated)->toBe('10.00');
    expect(CustomerCollection::where('company_id',$c->id)->sole()->earmarked_amount)->toBe('0.00');
});
