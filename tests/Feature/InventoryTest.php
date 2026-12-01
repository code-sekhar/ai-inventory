<?php

use App\InventoryDecimal;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\PermissionCatalog;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});

function inventoryFixture(string $role = 'Owner'): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    Membership::factory()->for($company)->for($user)->create();
    $branch = Branch::factory()->for($company)->create();
    $location = StockLocation::factory()->for($branch)->create(['company_id' => $company->id]);
    $member = Membership::where('company_id', $company->id)->where('user_id', $user->id)->sole();
    $member->branches()->attach($branch, ['company_id' => $company->id]);
    setPermissionsTeamId($company->id);
    $user->assignRole(Role::where('company_id', $company->id)->where('name', $role)->sole());
    setPermissionsTeamId(null);
    test()->actingAs($user)->withSession(['company_id' => $company->id]);

    return [$company, $user, $location];
}

function stockPayload(StockLocation $location, Product $product, string $kind = 'opening', string $quantity = '10', ?string $cost = '2.50', array $serials = []): array
{
    return ['kind' => $kind, 'location_id' => $location->id, 'request_key' => Str::uuid()->toString(), 'effective_date' => now()->toDateString(), 'reason' => 'Test inventory correction', 'lines' => [
        ['product_id' => $product->id, 'quantity' => $quantity, ...$cost !== null ? ['unit_cost' => $cost] : [], 'serials' => $serials],
    ]];
}

function stockDraft(array $payload): StockDocument
{
    test()->post('/inventory/documents', $payload)->assertSessionHasNoErrors()->assertRedirect();

    return StockDocument::where('request_key', $payload['request_key'])->sole();
}

function stockPosted(array $payload): StockDocument
{
    $document = stockDraft($payload);
    test()->post('/inventory/documents/'.$document->id.'/post')->assertSessionHasNoErrors()->assertRedirect();

    return $document->fresh();
}

function reverseStock(StockDocument $document): StockDocument
{
    test()->post('/inventory/documents/'.$document->id.'/reverse', ['reason' => 'Correct previous entry', 'request_key' => Str::uuid()->toString()])->assertSessionHasNoErrors();

    return StockDocument::where('reversal_of_id', $document->id)->sole();
}

function assertInventoryReconciles(): void
{
    foreach (InventoryBalance::all() as $balance) {
        $quantity = InventoryDecimal::of('0');
        $value = InventoryDecimal::of('0');
        foreach (StockMovement::where('company_id', $balance->company_id)->where('product_id', $balance->product_id)->where('location_id', $balance->location_id)->get() as $entry) {
            $quantity = $quantity->plus((string) $entry->quantity_delta);
            $value = $value->plus((string) $entry->value_delta);
        }
        expect(InventoryDecimal::quantity((string) $quantity))->toBe(InventoryDecimal::quantity((string) $balance->quantity));
        expect(InventoryDecimal::value((string) $value))->toBe(InventoryDecimal::value((string) $balance->value));
    }
}

test('opening posts exact stock and ledger only once', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $payload = stockPayload($location, $product);
    $draft = stockDraft($payload);
    $this->assertDatabaseCount('inventory_balances', 0);
    $this->post('/inventory/documents/'.$draft->id.'/post')->assertSessionHasNoErrors();
    $this->post('/inventory/documents/'.$draft->id.'/post')->assertSessionHasNoErrors();
    $balance = InventoryBalance::sole();
    expect((string) $balance->quantity)->toBe('10.000000');
    expect((string) $balance->value)->toBe('25.00000000');
    $this->assertDatabaseCount('stock_movements', 1);
    assertInventoryReconciles();
});

test('weighted average issues consume current value and clear residual at zero', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    stockPosted(stockPayload($location, $product, 'opening', '3', '1.00000001'));
    stockPosted(stockPayload($location, $product, 'positive', '2', '2.00000003'));
    stockPosted(stockPayload($location, $product, 'negative', '1', null));
    expect((string) InventoryBalance::sole()->value)->toBe('5.60000007');
    stockPosted(stockPayload($location, $product, 'negative', '4', null));
    expect((string) InventoryBalance::sole()->quantity)->toBe('0.000000');
    expect((string) InventoryBalance::sole()->value)->toBe('0.00000000');
    assertInventoryReconciles();
});

test('serial receipts issues and dependent reversals restore exact identities and values', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->serial()->create();
    $opening = stockPosted(stockPayload($location, $product, 'opening', '2', null, [['number' => ' sn-a ', 'cost' => '2.12345678'], ['number' => 'SN-B', 'cost' => '3.87654322']]));
    $issue = stockPosted(stockPayload($location, $product, 'negative', '1', null, [['number' => 'sn-a']]));
    expect(ProductSerial::where('number', 'SN-A')->sole()->state)->toBe('adjusted_out');
    $this->post('/inventory/documents/'.$opening->id.'/reverse', ['reason' => 'Invalid order', 'request_key' => Str::uuid()->toString()])->assertInvalid(['action']);
    reverseStock($issue);
    expect(ProductSerial::where('number', 'SN-A')->sole()->state)->toBe('in_stock');
    reverseStock($opening);
    expect((string) InventoryBalance::sole()->value)->toBe('0.00000000');
    expect(ProductSerial::where('state', 'adjusted_out')->count())->toBe(2);
    assertInventoryReconciles();
});

test('idempotent drafts return the original and reject altered input under the same key', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $payload = stockPayload($location, $product);
    $first = stockDraft($payload);
    $again = stockDraft($payload);
    expect($again->id)->toBe($first->id);
    $payload['lines'][0]['quantity'] = '11';
    $this->post('/inventory/documents', $payload)->assertInvalid(['request_key']);
    $this->assertDatabaseCount('stock_documents', 1);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('opening eligibility is not restored by reversal', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $opening = stockPosted(stockPayload($location, $product));
    reverseStock($opening);
    $next = stockDraft(stockPayload($location, $product));
    $this->post('/inventory/documents/'.$next->id.'/post')->assertInvalid(['lines' => 'Opening stock is allowed only before the first posted movement.']);
    expect((string) InventoryBalance::sole()->quantity)->toBe('0.000000');
    $this->assertDatabaseCount('stock_movements', 2);
});

test('large and fractional decimal values remain exact without float conversion', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    stockPosted(stockPayload($location, $product, 'opening', '100000000.000001', '123456.12345678'));
    expect((string) InventoryBalance::sole()->value)->toBe('12345612345678.12345612');
    stockPosted(stockPayload($location, $product, 'negative', '0.000001', null));
    expect((string) InventoryBalance::sole()->value)->toBe('12345612345678.00000000');
    stockPosted(stockPayload($location, $product, 'negative', '100000000', null));
    expect((string) InventoryBalance::sole()->value)->toBe('0.00000000');
    assertInventoryReconciles();
});

test('unit precision zero quantity and missing actual costs fail without stock changes', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create(['default_receipt_cost' => '999.00000000']);
    $product->unit->update(['quantity_precision' => 2]);
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '0'))->assertInvalid(['lines']);
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '1.001'))->assertInvalid(['lines']);
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '1', null))->assertInvalid(['lines']);
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '1.0000001'))->assertInvalid(['lines.0.quantity']);
    $this->assertDatabaseCount('stock_documents', 0);
    $this->assertDatabaseCount('inventory_balances', 0);
});

test('non-stock services never create stock documents balances or movements', function () {
    [$company, , $location] = inventoryFixture();
    $service = Product::factory()->for($company)->service()->create();
    $this->post('/inventory/documents', stockPayload($location, $service))->assertInvalid(['lines']);
    $this->assertDatabaseCount('stock_documents', 0);
    $this->assertDatabaseCount('inventory_balances', 0);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('insufficient stock rolls back a whole multi-line adjustment', function () {
    [$company, , $location] = inventoryFixture();
    $a = Product::factory()->for($company)->create();
    $b = Product::factory()->for($company)->create();
    $opening = stockPayload($location, $a);
    $opening['lines'][] = ['product_id' => $b->id, 'quantity' => '2', 'unit_cost' => '3', 'serials' => []];
    stockPosted($opening);
    $payload = stockPayload($location, $a, 'negative', '1', null);
    $payload['lines'][] = ['product_id' => $b->id, 'quantity' => '3', 'serials' => []];
    $draft = stockDraft($payload);
    $this->post('/inventory/documents/'.$draft->id.'/post')->assertInvalid(['lines' => 'Insufficient stock']);
    expect((string) InventoryBalance::where('product_id', $a->id)->sole()->quantity)->toBe('10.000000');
    expect((string) InventoryBalance::where('product_id', $b->id)->sole()->quantity)->toBe('2.000000');
    expect($draft->fresh()->state)->toBe('draft');
    expect($draft->lines()->whereNotNull('before_quantity')->count())->toBe(0);
    $this->assertDatabaseCount('stock_movements', 2);
    assertInventoryReconciles();
});

test('multi-line reversals check all dependencies before changing any balance', function () {
    [$company, , $location] = inventoryFixture();
    $a = Product::factory()->for($company)->create();
    $b = Product::factory()->for($company)->create();
    $payload = stockPayload($location, $a);
    $payload['lines'][] = ['product_id' => $b->id, 'quantity' => '2', 'unit_cost' => '3', 'serials' => []];
    $opening = stockPosted($payload);
    $later = stockPosted(stockPayload($location, $b, 'positive', '1', '4'));
    $this->post('/inventory/documents/'.$opening->id.'/reverse', ['reason' => 'Blocked atomic reversal', 'request_key' => Str::uuid()->toString()])->assertInvalid(['action']);
    expect(StockDocument::where('kind', 'reversal')->count())->toBe(0);
    expect((string) InventoryBalance::where('product_id', $a->id)->sole()->quantity)->toBe('10.000000');
    expect((string) InventoryBalance::where('product_id', $b->id)->sole()->quantity)->toBe('3.000000');
    reverseStock($later);
    reverseStock($opening);
    expect(InventoryBalance::all()->every(fn ($balance) => InventoryDecimal::of((string) $balance->quantity)->isZero()))->toBeTrue();
    assertInventoryReconciles();
});

test('posted documents cannot be edited deleted or reversed twice', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $doc = stockPosted(stockPayload($location, $product));
    $this->put('/inventory/documents/'.$doc->id, ['quantity' => '999'])->assertStatus(405);
    $this->delete('/inventory/documents/'.$doc->id)->assertStatus(405);
    $reversal = reverseStock($doc);
    $this->post('/inventory/documents/'.$doc->id.'/reverse', ['reason' => 'Again', 'request_key' => Str::uuid()->toString()])->assertInvalid(['action']);
    $this->post('/inventory/documents/'.$reversal->id.'/reverse', ['reason' => 'Reverse reversal', 'request_key' => Str::uuid()->toString()])->assertInvalid(['action']);
    expect($doc->fresh()->state)->toBe('posted');
    $this->assertDatabaseCount('stock_movements', 2);
});

test('serial submissions require whole quantities matching distinct normalized identities', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->serial()->create();
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '1.5', null, [['number' => 'A', 'cost' => '1']]))->assertInvalid(['lines']);
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '2', null, [['number' => 'A', 'cost' => '1']]))->assertInvalid(['lines']);
    $this->post('/inventory/documents', stockPayload($location, $product, 'opening', '2', null, [['number' => ' a ', 'cost' => '1'], ['number' => 'A', 'cost' => '1']]))->assertInvalid(['lines']);
    $this->assertDatabaseCount('product_serials', 0);
});

test('serial uniqueness is per product and an existing identity cannot be received twice', function () {
    [$company, , $location] = inventoryFixture();
    $a = Product::factory()->for($company)->serial()->create();
    $b = Product::factory()->for($company)->serial()->create();
    stockPosted(stockPayload($location, $a, 'opening', '1', null, [['number' => 'SHARED', 'cost' => '1']]));
    stockPosted(stockPayload($location, $b, 'opening', '1', null, [['number' => 'SHARED', 'cost' => '3']]));
    $duplicate = stockDraft(stockPayload($location, $a, 'positive', '1', null, [['number' => 'shared', 'cost' => '5']]));
    $this->post('/inventory/documents/'.$duplicate->id.'/post')->assertInvalid(['lines']);
    $this->assertDatabaseCount('product_serials', 2);
    $this->assertDatabaseCount('stock_movements', 2);
    assertInventoryReconciles();
});

test('an adjusted-out serial requires issue reversal and fully reversed receipts require explicit correction', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->serial()->create();
    $receipt = stockPosted(stockPayload($location, $product, 'opening', '1', null, [['number' => 'A', 'cost' => '5.12345678']]));
    $issue = stockPosted(stockPayload($location, $product, 'negative', '1', null, [['number' => 'A']]));
    $duplicate = stockDraft(stockPayload($location, $product, 'positive', '1', null, [['number' => 'A', 'cost' => '6']]));
    $this->post('/inventory/documents/'.$duplicate->id.'/post')->assertInvalid(['lines']);
    reverseStock($issue);
    reverseStock($receipt);
    $this->post('/inventory/documents/'.$duplicate->id.'/post')->assertInvalid(['lines']);
    $correction = stockPayload($location, $product, 'positive', '1', null, [['number' => 'A', 'cost' => '6.00000001']]);
    $correction['lines'][0]['restore_reversed_serials'] = true;
    $posted = stockPosted($correction);
    $this->assertDatabaseCount('product_serials', 1);
    expect((string) ProductSerial::sole()->receipt_cost)->toBe('6.00000001');
    reverseStock($posted);
    expect((string) ProductSerial::sole()->receipt_cost)->toBe('5.12345678');
    expect(ProductSerial::sole()->receipt_reversed)->toBeTrue();
    assertInventoryReconciles();
});

test('inactive products branches and locations reject posting while retaining history visibility', function (string $inactive) {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $draft = stockDraft(stockPayload($location, $product));
    match ($inactive) {
        'product' => $product->update(['is_active' => false]), 'branch' => $location->branch->update(['is_active' => false]), 'location' => $location->update(['is_active' => false])
    };
    $this->post('/inventory/documents/'.$draft->id.'/post')->assertInvalid([$inactive === 'product' ? 'lines' : 'location_id']);
    $this->get('/inventory/documents/'.$draft->id)->assertOk();
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['product', 'branch', 'location']);

test('product type unit precision and company currency are protected by historical transactions', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $posted = stockPosted(stockPayload($location, $product));
    reverseStock($posted);
    $data = ['name' => $product->name, 'sku' => $product->sku, 'type' => 'service', 'category_id' => $product->category_id, 'brand_id' => $product->brand_id, 'unit_id' => $product->unit_id, 'selling_price' => '25.00', 'low_stock_threshold' => '0', 'is_active' => true];
    $this->put('/products/'.$product->id, $data)->assertInvalid(['type']);
    $this->put('/catalog/units/'.$product->unit_id, ['name' => $product->unit->name, 'code' => $product->unit->code, 'quantity_precision' => 3, 'is_active' => true])->assertInvalid(['quantity_precision']);
    $this->put('/company', ['name' => $company->name, 'currency' => 'USD', 'timezone' => 'UTC'])->assertInvalid(['currency']);
    $this->delete('/locations/'.$location->id)->assertInvalid(['action']);
});

test('branch restrictions protect posting documents ledger and balances', function () {
    [$company, , $allowed] = inventoryFixture('Inventory Staff');
    $product = Product::factory()->for($company)->create();
    $branch = Branch::factory()->for($company)->create();
    $blocked = StockLocation::factory()->for($branch)->create(['company_id' => $company->id]);
    $this->post('/inventory/documents', stockPayload($blocked, $product))->assertForbidden();
    $foreignDoc = StockDocument::factory()->create(['company_id' => $company->id, 'branch_id' => $branch->id, 'location_id' => $blocked->id]);
    $this->get('/inventory/documents/'.$foreignDoc->id)->assertForbidden();
    $this->get('/inventory?location_id='.$blocked->id)->assertForbidden();
    $this->get('/inventory')->assertInertia(fn (AssertableInertia $page) => $page->has('records.data', 1)->where('records.data.0.location_id', $allowed->id));
});

test('cross-company documents and forged product or location ids are rejected', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $other = StockDocument::factory()->create();
    $this->get('/inventory/documents/'.$other->id)->assertNotFound();
    $this->post('/inventory/documents/'.$other->id.'/post')->assertNotFound();
    $this->post('/inventory/documents/'.$other->id.'/reverse', ['reason' => 'Forged', 'request_key' => Str::uuid()->toString()])->assertNotFound();
    $forged = Product::factory()->create();
    $this->post('/inventory/documents', stockPayload($location, $forged))->assertInvalid(['lines.0.product_id']);
    $this->post('/inventory/documents', [...stockPayload($location, $product), 'location_id' => $other->location_id])->assertInvalid(['location_id']);
});

test('low-stock includes unreceived active products and compares decimals exactly', function () {
    [$company, , $location] = inventoryFixture();
    $low = Product::factory()->for($company)->create(['low_stock_threshold' => '2.000000']);
    $disabled = Product::factory()->for($company)->create(['low_stock_threshold' => '0.000000']);
    Product::factory()->for($company)->service()->create();
    $this->get('/inventory/low-stock')->assertInertia(fn (AssertableInertia $page) => $page->has('records.data', 1)->where('records.data.0.product_id', $low->id)->where('records.data.0.quantity', '0.000000'));
    stockPosted(stockPayload($location, $low, 'opening', '2.000001', '1'));
    $this->get('/inventory/low-stock')->assertInertia(fn (AssertableInertia $page) => $page->has('records.data', 0));
});

test('actual cost and valuation are omitted unless both cost permissions are held', function (array $extraPermissions) {
    [$company, $user, $location] = inventoryFixture();
    $product = Product::factory()->for($company)->serial()->create(['default_receipt_cost' => '12345.67890123']);
    $doc = stockPosted(stockPayload($location, $product, 'opening', '1', null, [['number' => 'SECRET-COST', 'cost' => '12345.67890123']]));
    $serial = ProductSerial::sole();
    $role = Role::create(['company_id' => $company->id, 'name' => 'Restricted stock operator', 'guard_name' => 'web']);
    $role->syncPermissions(['products.view', 'inventory.view', 'inventory.adjust', 'inventory.ledger.view', 'audit.view', ...$extraPermissions]);
    setPermissionsTeamId($company->id);
    $user->syncRoles([$role]);
    setPermissionsTeamId(null);
    $this->get('/inventory')->assertInertia(fn (AssertableInertia $page) => $page->missing('records.data.0.value')->missing('records.data.0.average_cost'));
    $this->get('/inventory/ledger')->assertInertia(fn (AssertableInertia $page) => $page->missing('records.data.0.value_delta')->missing('records.data.0.resulting_value'));
    $this->get('/inventory/documents/'.$doc->id)->assertInertia(fn (AssertableInertia $page) => $page->missing('document.value_change')->missing('document.lines.0.unit_cost')->missing('document.lines.0.serials.0.cost')->missing('document.lines.0.before_value')->missing('document.payload_hash'));
    $this->get('/inventory/serials')->assertInertia(fn (AssertableInertia $page) => $page->missing('records.data.0.receipt_cost'));
    $this->get('/inventory/serials/'.$serial->id)->assertInertia(fn (AssertableInertia $page) => $page->missing('serial.receipt_cost')->missing('records.data.0.value_delta'));
    $this->get('/inventory/documents/create?kind=positive')->assertForbidden();
    $negative = stockPosted(stockPayload($location, $product, 'negative', '1', null, [['number' => 'SECRET-COST']]));
    expect($negative->state)->toBe('posted');
    foreach (AuditLog::where('event', 'like', 'inventory.%')->get() as $entry) {
        expect(json_encode($entry->changes))->not->toContain('12345.67890123');
    }
    assertInventoryReconciles();
})->with([[[]], [['products.view_cost']], [['inventory.view_valuation']]]);

test('domain models protect posted records from ordinary mutation as well as HTTP edits', function () {
    [$company, , $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $doc = stockPosted(stockPayload($location, $product));
    expect(fn () => $doc->update(['reason' => 'Tampered']))->toThrow(LogicException::class);
    expect(fn () => $doc->lines()->first()->update(['quantity' => '999']))->toThrow(LogicException::class);
    expect(fn () => StockMovement::sole()->update(['value_delta' => '999']))->toThrow(LogicException::class);
    expect(fn () => $doc->delete())->toThrow(LogicException::class);
    assertInventoryReconciles();
});

test('inventory audit history is restricted to authorized branches without exposing costs', function () {
    [$company, $user, $location] = inventoryFixture();
    $product = Product::factory()->for($company)->create();
    $allowed = stockPosted(stockPayload($location, $product));
    $branch = Branch::factory()->for($company)->create();
    $other = StockLocation::factory()->for($branch)->create(['company_id' => $company->id]);
    $hidden = stockPosted(stockPayload($other, $product));
    $role = Role::create(['company_id' => $company->id, 'name' => 'Branch auditor', 'guard_name' => 'web']);
    $role->syncPermissions(['dashboard.view', 'audit.view']);
    setPermissionsTeamId($company->id);
    $user->syncRoles([$role]);
    setPermissionsTeamId(null);
    $this->get('/workspace/audit')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('records.data', function ($rows) use ($allowed, $hidden) {
            $subjects = collect($rows)->pluck('subject');

            return $subjects->contains($allowed->reference) && ! $subjects->contains($hidden->reference);
        }));
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('activity', fn ($rows) => ! collect($rows)->pluck('subject')->contains($hidden->reference)));
});
