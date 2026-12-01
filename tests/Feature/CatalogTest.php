<?php

use App\CatalogService;
use App\CompanyContext;
use App\FoundationService;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Membership;
use App\Models\Product;
use App\Models\User;
use App\PermissionCatalog;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});

function catalogFixture(string $role = 'Owner'): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    Membership::factory()->for($company)->for($user)->create();
    setPermissionsTeamId($company->id);
    $user->assignRole(Role::where('company_id', $company->id)->where('name', $role)->sole());
    setPermissionsTeamId(null);
    test()->actingAs($user)->withSession(['company_id' => $company->id]);

    return [$company, $user];
}

function productPayload(Product $product): array
{
    return ['name' => 'Edited product', 'sku' => $product->sku, 'barcode' => $product->barcode, 'type' => $product->type,
        'category_id' => $product->category_id, 'brand_id' => $product->brand_id, 'unit_id' => $product->unit_id,
        'selling_price' => '50.25', 'low_stock_threshold' => '3', 'is_active' => true];
}

test('guests cannot reach catalog and inventory screens', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/products', '/products/create', '/catalog/categories', '/catalog/brands', '/catalog/units', '/inventory', '/inventory/documents/create']);

test('company catalog records support create update deactivation and normalized uniqueness', function (string $section) {
    [$company] = catalogFixture();
    $data = ['name' => '  Accessories  ', 'code' => ' acc ', 'is_active' => true, ...$section === 'units' ? ['quantity_precision' => 6] : []];
    $this->post('/catalog/'.$section, $data)->assertSessionHasNoErrors();
    $record = (new CatalogService(app(CompanyContext::class), app(FoundationService::class)))->model($section)::where('company_id', $company->id)->sole();
    expect($record->name)->toBe('Accessories');
    expect($record->code)->toBe('ACC');
    $this->post('/catalog/'.$section, [...$data, 'name' => 'ACCESSORIES', 'code' => 'OTHER'])->assertInvalid(['name_key']);
    $this->put('/catalog/'.$section.'/'.$record->id, [...$data, 'is_active' => false])->assertSessionHasNoErrors();
    expect($record->fresh()->is_active)->toBeFalse();
    $this->get('/catalog/'.$section.'?status=inactive&sort=name&search=access')->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
    $this->delete('/catalog/'.$section.'/'.$record->id)->assertStatus(405);
})->with(['categories', 'brands', 'units']);

test('product creation stores exact prices and company unique normalized identifiers', function () {
    [$company] = catalogFixture();
    $reference = Product::factory()->for($company)->create();
    $data = [...productPayload($reference), 'name' => 'USB cable', 'sku' => ' usb-1 ', 'barcode' => ' bar-1 ', 'selling_price' => '19.95', 'default_receipt_cost' => '3.12345678'];
    $this->post('/products', $data)->assertSessionHasNoErrors();
    $product = Product::where('company_id', $company->id)->where('sku', 'USB-1')->sole();
    expect((string) $product->selling_price)->toBe('19.95');
    expect((string) $product->default_receipt_cost)->toBe('3.12345678');
    expect($product->barcode)->toBe('BAR-1');
    $this->post('/products', $data)->assertInvalid(['sku', 'barcode']);
    $this->assertDatabaseMissing('audit_logs', ['subject' => '3.12345678']);
    expect(json_encode(AuditLog::where('event', 'product.created')->sole()->changes))->not->toContain('3.12345678');
});

test('forged catalog references and cross-company edits are rejected', function () {
    [$company] = catalogFixture();
    $own = Product::factory()->for($company)->create();
    $foreign = Product::factory()->create();
    $this->put('/products/'.$own->id, [...productPayload($own), 'category_id' => $foreign->category_id])->assertInvalid(['category_id']);
    $this->put('/products/'.$foreign->id, [...productPayload($own), 'sku' => 'FOREIGN-EDIT'])->assertNotFound();
    $this->get('/products/'.$foreign->id)->assertNotFound();
    $this->get('/products/'.$foreign->id.'/edit')->assertNotFound();
    $this->get('/products')->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $own->id));
});

test('new inactive references and serial fractional units are refused', function () {
    [$company] = catalogFixture();
    $product = Product::factory()->for($company)->create();
    $inactive = Brand::factory()->for($company)->create(['is_active' => false]);
    $this->put('/products/'.$product->id, [...productPayload($product), 'brand_id' => $inactive->id])->assertInvalid(['brand_id']);
    $this->put('/products/'.$product->id, [...productPayload($product), 'type' => 'serial'])->assertInvalid(['unit_id']);
    $this->put('/products/'.$product->id, [...productPayload($product), 'type' => 'service'])->assertInvalid(['low_stock_threshold']);
});

test('Cashier lookup never receives receipt costs and cannot edit products', function () {
    [$company] = catalogFixture('Cashier');
    $product = Product::factory()->for($company)->create(['default_receipt_cost' => '12345.67890123']);
    $this->get('/products')->assertInertia(fn (Assert $page) => $page->where('records.data.0.selling_price', '25.00')->missing('records.data.0.default_receipt_cost'));
    $this->get('/products/'.$product->id)->assertInertia(fn (Assert $page) => $page->missing('product.default_receipt_cost')->where('records', null));
    $this->get('/products/'.$product->id.'/edit')->assertForbidden();
    $this->put('/products/'.$product->id, productPayload($product))->assertForbidden();
    $this->get('/inventory')->assertForbidden();
});

test('a product editor without cost rights cannot read or submit cost fields', function () {
    [$company, $user] = catalogFixture('Cashier');
    $custom = Role::create(['name' => 'Catalog editor', 'guard_name' => 'web', 'company_id' => $company->id]);
    $custom->syncPermissions(['products.view', 'products.update']);
    setPermissionsTeamId($company->id);
    $user->syncRoles([$custom]);
    setPermissionsTeamId(null);
    $product = Product::factory()->for($company)->create(['default_receipt_cost' => '12345.67890123']);
    $this->get('/products/'.$product->id.'/edit')->assertInertia(fn (Assert $page) => $page->missing('product.default_receipt_cost'));
    $this->put('/products/'.$product->id, [...productPayload($product), 'default_receipt_cost' => '1'])->assertInvalid(['default_receipt_cost']);
    $this->put('/products/'.$product->id, [...productPayload($product), 'default_receipt_cost' => null])->assertSessionHasNoErrors();
    expect((string) $product->fresh()->default_receipt_cost)->toBe('12345.67890123');
});

test('a platform administrator alone has no company catalog authority', function () {
    $admin = User::factory()->platformAdmin()->create();
    $product = Product::factory()->create();
    $this->actingAs($admin)->withSession(['company_id' => $product->company_id])->get('/products')->assertForbidden();
    $this->post('/products', productPayload($product))->assertForbidden();
});

test('catalog names and codes may be reused in different companies', function () {
    [$company] = catalogFixture();
    Category::factory()->create(['name' => 'Accessories', 'name_key' => 'accessories', 'code' => 'ACC']);
    $this->post('/catalog/categories', ['name' => 'Accessories', 'code' => 'ACC', 'is_active' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('categories', ['company_id' => $company->id, 'code' => 'ACC']);
});
