<?php

use App\FoundationService;
use App\Models\Customer;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

test('prepare a guarded disposable usability browser installation', function () {
    if (getenv('MVP_BROWSER_FIXTURE') !== '1') {
        $this->markTestSkipped('Explicit disposable browser preparation only.');
    }
    if (DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'mvp_browser' || (int) config('database.connections.pgsql.port') !== 55439) {
        throw new RuntimeException('Refusing application database for browser preparation.');
    }
    $server = DB::selectOne("SELECT current_database() AS name,current_setting('port') AS port");
    expect($server->name)->toBe('mvp_browser');
    expect((int) $server->port)->toBe(55439);
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    expect(User::count())->toBe(0);
    $owner = User::factory()->create(['name' => 'Repair Pilot Owner', 'email' => 'mvp-repair@example.test', 'password' => 'Disposable-Verification!2026']);
    $company = app(FoundationService::class)->createCompany($owner, ['name' => 'Labour Only Repairs', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
    $location = StockLocation::where('company_id', $company->id)->sole();
    Product::factory()->for($company)->create(['name' => 'Diagnostics and labour', 'type' => 'service', 'sku' => 'LABOUR', 'selling_price' => '50']);
    Customer::factory()->create(['company_id' => $company->id, 'name' => 'Repair Pilot Customer', 'code' => 'REPAIR-CUSTOMER']);
    foreach (['Cashier' => 'mvp-cashier@example.test', 'Technician' => 'mvp-tech@example.test'] as $role => $email) {
        $user = User::factory()->create(['name' => 'Pilot '.$role, 'email' => $email, 'password' => 'Disposable-Verification!2026']);
        $member = Membership::factory()->for($company)->for($user)->create();
        $member->branches()->attach($location->branch_id, ['company_id' => $company->id]);
        setPermissionsTeamId($company->id);
        $user->assignRole(Role::where('company_id', $company->id)->where('name', $role)->sole());
    }
    $platform = User::factory()->create(['name' => 'Disposable Platform Operator', 'email' => 'mvp-platform@example.test', 'password' => 'Disposable-Verification!2026']);
    $platform->forceFill(['is_platform_admin' => true])->save();
    $token = Str::random(64);
    Invitation::create(['company_id' => $company->id, 'invited_by' => $owner->id, 'email' => 'mvp-invited@example.test', 'token_hash' => hash('sha256', $token), 'role_ids' => [Role::where('company_id', $company->id)->where('name', 'Cashier')->sole()->id], 'branch_ids' => [$location->branch_id], 'expires_at' => now()->addDay()]);
    file_put_contents(storage_path('framework/testing/mvp-invitation.json'), json_encode(['token' => $token]));
    setPermissionsTeamId(null);
});
