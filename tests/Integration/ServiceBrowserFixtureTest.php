<?php

use App\CompanyContext;
use App\FoundationService;
use App\InventoryService;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

test('prepare only explicitly disposable service browser fixture', function () {
    if (getenv('PHASE5_BROWSER_FIXTURE') !== '1') {
        $this->markTestSkipped('Explicit browser fixture preparation only.');
    }if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase5_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing application data for service browser fixtures.');
    }expect(DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port")->name)->toBe('phase5_browser');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $owner = User::factory()->create(['name' => 'Service Verification Owner', 'email' => 'phase5-owner@example.test', 'password' => 'Disposable-Verification!2026']);
    $company = app(FoundationService::class)->createCompany($owner, ['name' => 'Service Verification Electronics', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
    $context = app(CompanyContext::class);
    $context->company = $company;
    $context->membership = Membership::where('company_id', $company->id)->where('user_id', $owner->id)->sole();
    setPermissionsTeamId($company->id);
    $loc = StockLocation::where('company_id', $company->id)->sole();
    $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Service Browser Customer', 'code' => 'SERVICE-CUSTOMER']);
    $part = Product::factory()->for($company)->create(['name' => 'Replacement charging port', 'sku' => 'PART-PORT', 'selling_price' => '20', 'low_stock_threshold' => '1']);
    $part->unit->update(['quantity_precision' => 6]);
    $labour = Product::factory()->for($company)->create(['name' => 'Diagnosis and fitting', 'sku' => 'LABOUR-TEST', 'type' => 'service', 'selling_price' => '50', 'low_stock_threshold' => '0']);
    $serial = Product::factory()->for($company)->create(['name' => 'Tracked repair module', 'sku' => 'SERIAL-MODULE', 'type' => 'serial', 'selling_price' => '100', 'low_stock_threshold' => '1']);
    $serial->unit->update(['quantity_precision' => 0]);
    $doc = app(InventoryService::class)->draft($owner, ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Disposable service browser opening only', 'lines' => [['product_id' => $part->id, 'quantity' => '10', 'unit_cost' => '3', 'serials' => []], ['product_id' => $serial->id, 'quantity' => '1', 'unit_cost' => null, 'serials' => [['number' => 'MODULE-TEST-01', 'cost' => '12.12345678']]]]]);
    app(InventoryService::class)->post($owner, $doc->id);
    CashRegister::factory()->create(['company_id' => $company->id, 'branch_id' => $loc->branch_id, 'code' => 'SERVICE-REG', 'name' => 'Service counter']);
    $tech = User::factory()->create(['name' => 'Assigned Verification Technician', 'email' => 'phase5-tech@example.test', 'password' => 'Disposable-Verification!2026']);
    $member = Membership::factory()->for($company)->for($tech)->create();
    $member->branches()->attach($loc->branch_id, ['company_id' => $company->id]);
    $tech->assignRole(Role::where('company_id', $company->id)->where('name', 'Technician')->sole());
    file_put_contents(storage_path('app/phase5-verification/browser-fixture.json'), json_encode(['company' => $company->id, 'owner' => $owner->id, 'technician' => $tech->id, 'location' => $loc->id, 'customer' => $customer->id, 'part' => $part->id, 'labour' => $labour->id, 'serial' => $serial->id], JSON_PRETTY_PRINT));
});
