<?php

use App\CompanyContext;
use App\InventoryService;
use App\Models\Branch;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

beforeEach(function () {
    if (getenv('PHASE2_POSTGRES_TEST') !== '1') {
        $this->markTestSkipped('Explicit disposable PostgreSQL configuration is required.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase2_concurrency' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing integration setup outside the dedicated phase2_concurrency database on port 55439.');
    }
    $server = DB::selectOne("SELECT current_database() AS name, current_setting('port') AS port");
    expect($server->name)->toBe('phase2_concurrency');
    expect((int) $server->port)->toBe(55439);
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});

function concurrencyFixture(): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    $member = Membership::factory()->for($company)->for($user)->create();
    $branch = Branch::factory()->for($company)->create();
    $location = StockLocation::factory()->for($branch)->create(['company_id' => $company->id]);
    $product = Product::factory()->for($company)->create();
    setPermissionsTeamId($company->id);
    $user->assignRole(Role::where('company_id', $company->id)->where('name', 'Owner')->sole());
    $context = app(CompanyContext::class);
    $context->company = $company;
    $context->membership = $member;

    return [$company, $user, $location, $product];
}

function concurrencyPayload(StockLocation $location, Product $product, string $kind, string $quantity): array
{
    return ['kind' => $kind, 'location_id' => $location->id, 'request_key' => Str::uuid()->toString(), 'effective_date' => now()->toDateString(), 'reason' => 'Concurrency fixture', 'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'serials' => [], ...$kind !== 'negative' ? ['unit_cost' => '2'] : []]]];
}

function contend(Company $company, User $user, array $inputs, Product $product, bool $companyLock = false): array
{
    $directory = storage_path('framework/testing/contention-'.Str::uuid());
    mkdir($directory, 0700, true);
    $environment = [
        'PHASE2_POSTGRES_TEST' => '1', 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55439',
        'DB_DATABASE' => 'phase2_concurrency', 'DB_USERNAME' => config('database.connections.pgsql.username'), 'DB_PASSWORD' => '', 'DB_URL' => '',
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
            $process = new Process([PHP_BINARY, base_path('tests/Support/inventory-worker.php'), $directory.'/'.$index.'.json', $directory.'/'.$index.'.ready'], base_path(), $environment);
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

test('independent PostgreSQL decrements contend and cannot oversell', function () {
    [$company, $user, $location, $product] = concurrencyFixture();
    $service = app(InventoryService::class);
    $opening = $service->draft($user, concurrencyPayload($location, $product, 'opening', '10'));
    $service->post($user, $opening->id);
    $a = $service->draft($user, concurrencyPayload($location, $product, 'negative', '7'));
    $b = $service->draft($user, concurrencyPayload($location, $product, 'negative', '7'));
    $results = contend($company, $user, [['operation' => 'post', 'document_id' => $a->id], ['operation' => 'post', 'document_id' => $b->id]], $product);
    $counts = array_count_values(array_column($results, 'status'));
    expect($counts['ok'])->toBe(1);
    expect($counts['rejected'])->toBe(1);
    $balance = InventoryBalance::where('product_id', $product->id)->sole();
    expect((string) $balance->quantity)->toBe('3.000000');
    expect((string) $balance->value)->toBe('6.00000000');
    expect(StockMovement::where('product_id', $product->id)->count())->toBe(2);
});

test('independent openings contend before first-balance creation and only one posts', function () {
    [$company, $user, $location, $product] = concurrencyFixture();
    $service = app(InventoryService::class);
    $a = $service->draft($user, concurrencyPayload($location, $product, 'opening', '5'));
    $b = $service->draft($user, concurrencyPayload($location, $product, 'opening', '5'));
    $results = contend($company, $user, [['operation' => 'post', 'document_id' => $a->id], ['operation' => 'post', 'document_id' => $b->id]], $product);
    $counts = array_count_values(array_column($results, 'status'));
    expect($counts['ok'])->toBe(1);
    expect($counts['rejected'])->toBe(1);
    expect(InventoryBalance::where('product_id', $product->id)->count())->toBe(1);
    expect((string) InventoryBalance::where('product_id', $product->id)->sole()->quantity)->toBe('5.000000');
    expect(StockMovement::where('product_id', $product->id)->count())->toBe(1);
});

test('duplicate PostgreSQL submissions contend and claim a request key once', function () {
    [$company, $user, $location, $product] = concurrencyFixture();
    $payload = concurrencyPayload($location, $product, 'opening', '5');
    $results = contend($company, $user, [['operation' => 'draft', 'payload' => $payload], ['operation' => 'draft', 'payload' => $payload]], $product, true);
    expect($results[0]['status'])->toBe('ok');
    expect($results[1]['status'])->toBe('ok');
    expect($results[0]['document_id'])->toBe($results[1]['document_id']);
    expect(StockDocument::where('company_id', $company->id)->where('request_key', $payload['request_key'])->count())->toBe(1);
    expect(InventoryBalance::where('product_id', $product->id)->count())->toBe(0);
});
