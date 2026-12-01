<?php

use App\CompanyContext;
use App\FoundationService;
use App\InventoryService;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\StockLocation;
use App\Models\User;
use App\SalesService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

test('prepare explicitly disposable Phase 4 browser fixtures', function () {
    if (getenv('PHASE4_BROWSER_FIXTURE') !== '1') {
        $this->markTestSkipped('Explicit disposable browser preparation only.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase4_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing application database browser fixtures.');
    }
    expect(DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port")->name)->toBe('phase4_browser');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $u = User::factory()->create(['email' => 'phase4-browser@example.test', 'password' => 'Disposable-Verification!2026', 'name' => 'Verification Owner']);
    $c = app(FoundationService::class)->createCompany($u, ['name' => 'Verification Electronics', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
    $ctx = app(CompanyContext::class);
    $ctx->company = $c;
    $ctx->membership = Membership::where('company_id', $c->id)->where('user_id', $u->id)->sole();
    setPermissionsTeamId($c->id);
    $loc = StockLocation::where('company_id', $c->id)->firstOrFail();
    $normal = Product::factory()->for($c)->create(['name' => 'USB Cable', 'sku' => 'USB-TEST', 'selling_price' => '100.00']);
    $normal->unit->update(['quantity_precision' => 6]);
    $serial = Product::factory()->for($c)->create(['name' => 'Laptop', 'sku' => 'LAP-TEST', 'type' => 'serial', 'selling_price' => '1000.00']);
    $serial->unit->update(['quantity_precision' => 0]);
    $service = Product::factory()->for($c)->create(['name' => 'Device setup', 'sku' => 'SETUP-TEST', 'type' => 'service', 'selling_price' => '50.00', 'low_stock_threshold' => '0']);
    $doc = app(InventoryService::class)->draft($u, ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Disposable browser stock only', 'lines' => [['product_id' => $normal->id, 'quantity' => '20', 'unit_cost' => '30', 'serials' => []], ['product_id' => $serial->id, 'quantity' => '2', 'unit_cost' => null, 'serials' => [['number' => 'BROWSER-LAP-01', 'cost' => '500.12345678'], ['number' => 'BROWSER-LAP-02', 'cost' => '600.00000001']]]]]);
    app(InventoryService::class)->post($u, $doc->id);
    Customer::factory()->create(['company_id' => $c->id, 'code' => 'BROWSER-CUSTOMER', 'name' => 'Browser customer']);
    CashRegister::factory()->create(['company_id' => $c->id, 'branch_id' => $loc->branch_id, 'name' => 'Counter one', 'code' => 'REG-ONE']);
    $cashier = User::factory()->create(['email' => 'phase4-cashier@example.test', 'password' => 'Disposable-Verification!2026', 'name' => 'Verification Cashier']);
    $m = Membership::factory()->for($c)->for($cashier)->create();
    $m->branches()->attach($loc->branch_id, ['company_id' => $c->id]);
    $cashier->assignRole(Role::where('company_id', $c->id)->where('name', 'Cashier')->sole());
    file_put_contents(storage_path('app/phase4-verification/browser-fixture.json'), json_encode(['company' => $c->id, 'location' => $loc->id, 'branch' => $loc->branch_id, 'normal' => $normal->id, 'serial' => $serial->id, 'service' => $service->id], JSON_PRETTY_PRINT));
});

test('prepare long invoice only inside the existing disposable print fixture', function () {
    if (getenv('PHASE4_PRINT_FIXTURE') !== '1') {
        $this->markTestSkipped('Explicit disposable print fixture only.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase4_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing print fixtures outside phase4_browser:55439.');
    }
    $key = '00000000-0000-4000-8000-000000000044';
    $existing = SalesInvoice::where('request_key', $key)->first();
    if ($existing) {
        expect($existing->lines()->count())->toBe(44);

        return;
    }
    DB::transaction(function () use ($key) {
        $company = Company::findOrFail(1);
        $user = User::where('email', 'phase4-browser@example.test')->sole();
        $context = app(CompanyContext::class);
        $context->company = $company;
        $context->membership = Membership::where('company_id', 1)->where('user_id', $user->id)->sole();
        setPermissionsTeamId(1);
        $base = Product::findOrFail(3);
        $lines = [];
        for ($i = 1; $i <= 44; $i++) {
            $p = Product::factory()->for($company)->create(['name' => 'Print verification installation and accessories item '.$i.' with extended snapshot description', 'sku' => 'PRINT-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'type' => 'service', 'selling_price' => '1.01', 'low_stock_threshold' => '0', 'category_id' => $base->category_id, 'brand_id' => $base->brand_id, 'unit_id' => $base->unit_id]);
            $lines[] = ['product_id' => $p->id, 'quantity' => '1', 'unit_price' => '1.01', 'line_discount' => '0.01', 'serial_ids' => []];
        }
        $invoice = app(SalesService::class)->checkout($user, ['request_key' => $key, 'location_id' => 1, 'customer_id' => 2, 'order_discount' => '0.13', 'notes' => 'Disposable 44-line pagination and print verification only.', 'lines' => $lines, 'payments' => [['method' => 'upi', 'amount' => '43.87', 'reference' => 'Print fixture manual record']]]);
        expect($invoice->lines()->count())->toBe(44);
        expect($invoice->total)->toBe('43.87');
        file_put_contents(storage_path('app/phase4-verification/long-invoice.json'), json_encode(['id' => $invoice->id, 'reference' => $invoice->reference, 'total' => $invoice->total, 'lines' => 44], JSON_PRETTY_PRINT));
    });
});
