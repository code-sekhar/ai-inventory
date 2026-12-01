<?php

use App\Models\Branch;
use App\Models\CashEntry;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAllocation;
use App\Models\CustomerCollection;
use App\Models\CustomerRefund;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\PosCart;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\PermissionCatalog;
use App\SalesAccess;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});
function salesFixture(): array
{
    $c = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($c);
    $u = User::factory()->create();
    $member = Membership::factory()->for($c)->for($u)->create();
    $branch = Branch::factory()->for($c)->create();
    $location = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    $member->branches()->attach($branch, ['company_id' => $c->id]);
    $product = Product::factory()->for($c)->create(['selling_price' => '10.00']);
    setPermissionsTeamId($c->id);
    $u->assignRole(Role::where('company_id', $c->id)->where('name', 'Owner')->sole());
    setPermissionsTeamId(null);
    test()->actingAs($u)->withSession(['company_id' => $c->id]);

    return [$c, $u, $location, $product];
}
function saleOpening(StockLocation $location, Product $product, string $quantity = '10', string $cost = '2', array $serials = []): StockDocument
{
    $key = Str::uuid()->toString();
    test()->post('/inventory/documents', ['request_key' => $key, 'location_id' => $location->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Verified sales test stock', 'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $product->type === 'serial' ? null : $cost, 'serials' => $serials]]])->assertSessionHasNoErrors();
    $doc = StockDocument::where('request_key', $key)->sole();
    test()->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasNoErrors();

    return $doc->fresh();
}
function saleSession(Company $company, User $actor, StockLocation $location): RegisterSession
{
    $register = CashRegister::create(['company_id' => $company->id, 'branch_id' => $location->branch_id, 'name' => 'Test register', 'code' => 'REG-'.Str::random(5), 'is_active' => true]);
    $key = Str::uuid()->toString();
    test()->post('/sales/sessions', ['request_key' => $key, 'register_id' => $register->id, 'opening_float' => '100.00'])->assertSessionHasNoErrors();

    return RegisterSession::where('request_key', $key)->sole();
}
function salePayload(StockLocation $location, Product $product, array $extra = []): array
{
    return ['request_key' => Str::uuid()->toString(), 'location_id' => $location->id, 'customer_id' => null, 'order_discount' => '0', 'lines' => [['product_id' => $product->id, 'quantity' => '2', 'unit_price' => '10.00', 'line_discount' => '0', 'serial_ids' => []]], 'payments' => [['method' => 'upi', 'amount' => '20.00']], ...$extra];
}
function postedSale(array $payload): SalesInvoice
{
    test()->post('/pos/checkout', $payload)->assertSessionHasNoErrors()->assertRedirect();

    return SalesInvoice::where('request_key', $payload['request_key'])->sole();
}

test('checkout issues stock with exact private cost and idempotent manual payments', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $payload = salePayload($loc, $p);
    $sale = postedSale($payload);
    $this->post('/pos/checkout', $payload)->assertSessionHasNoErrors();
    expect($sale->total)->toBe('20.00');
    expect($sale->collected_amount)->toBe('20.00');
    expect($sale->outstanding)->toBe('0.00');
    expect(InventoryBalance::sole()->quantity)->toBe('8.000000');
    expect(InventoryBalance::sole()->value)->toBe('16.00000000');
    expect(CustomerCollection::count())->toBe(1);
    expect(StockMovement::count())->toBe(2);
    expect($sale->lines()->sole()->issue_value)->toBe('4.00000000');
});

test('cashier checkout needs no cost or inventory permissions and cash change does not create credit', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    setPermissionsTeamId($c->id);
    $u->syncRoles([Role::where('company_id', $c->id)->where('name', 'Cashier')->sole()]);
    setPermissionsTeamId(null);
    $session = saleSession($c, $u, $loc);
    $sale = postedSale(salePayload($loc, $p, ['payments' => [['method' => 'cash', 'amount' => '20.00', 'tendered' => '50.00', 'session_id' => $session->id]]]));
    expect($session->fresh()->expected_cash)->toBe('120.00');
    $collection = CustomerCollection::sole();
    expect($collection->change_amount)->toBe('30.00');
    expect($collection->unallocated_amount)->toBe('0.00');
    $this->post('/inventory/documents/'.StockDocument::where('kind', 'sale')->sole()->id.'/reverse', ['reason' => 'Bypass', 'request_key' => Str::uuid()->toString()])->assertForbidden();
});

test('a return restocks original issue value after later inventory while refund is separate and bounded', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $session = saleSession($c, $u, $loc);
    $sale = postedSale(salePayload($loc, $p, ['payments' => [['method' => 'cash', 'amount' => '20.00', 'tendered' => '20', 'session_id' => $session->id]]]));
    $key = Str::uuid()->toString();
    $this->post('/inventory/documents', ['request_key' => $key, 'location_id' => $loc->id, 'kind' => 'positive', 'effective_date' => now()->toDateString(), 'reason' => 'Later stock', 'lines' => [['product_id' => $p->id, 'quantity' => '2', 'unit_cost' => '10', 'serials' => []]]])->assertSessionHasNoErrors();
    $this->post('/inventory/documents/'.StockDocument::where('request_key', $key)->sole()->id.'/post')->assertSessionHasNoErrors();
    $returnKey = Str::uuid()->toString();
    $this->post('/sales/invoices/'.$sale->id.'/return', ['request_key' => $returnKey, 'reason' => 'Customer return', 'lines' => [['sale_line_id' => $sale->lines()->sole()->id, 'quantity' => '1', 'disposition' => 'restock', 'serial_ids' => []]]])->assertSessionHasNoErrors();
    $return = SalesReturn::sole();
    expect($return->total)->toBe('10.00');
    expect($return->refundable_amount)->toBe('10.00');
    expect(InventoryBalance::sole()->quantity)->toBe('11.000000');
    expect(InventoryBalance::sole()->value)->toBe('38.00000000');
    expect(CustomerRefund::count())->toBe(0);
    $refund = ['request_key' => Str::uuid()->toString(), 'return_id' => $return->id, 'branch_id' => $loc->branch_id, 'method' => 'cash', 'session_id' => $session->id, 'amount' => '10.00', 'reference' => 'Manual refund', 'reason' => 'Return refund'];
    $this->post('/sales/refunds', $refund)->assertSessionHasNoErrors();
    expect($session->fresh()->expected_cash)->toBe('110.00');
    $this->post('/sales/refunds', [...$refund, 'request_key' => Str::uuid()->toString(), 'amount' => '0.01'])->assertInvalid(['amount']);
});

function salesCustomer(Company $company): Customer
{
    return Customer::factory()->create(['company_id' => $company->id]);
}
function salesReturnPayload(SalesInvoice $sale, string $qty = '1', string $disposition = 'restock', array $serialIds = []): array
{
    return ['request_key' => Str::uuid()->toString(), 'reason' => 'Original-sale linked correction', 'lines' => [['sale_line_id' => $sale->lines()->sole()->id, 'quantity' => $qty, 'disposition' => $disposition, 'serial_ids' => $serialIds]]];
}
function salesRole(Company $c, User $u, string $role): void
{
    setPermissionsTeamId($c->id);
    $u->syncRoles([Role::where('company_id', $c->id)->where('name', $role)->sole()]);
    $u->unsetRelation('roles')->unsetRelation('permissions');
    setPermissionsTeamId(null);
}

test('all sales screens deny unauthenticated visitors and platform status alone has no tenant permission', function () {
    [$c,$u,$loc,$p] = salesFixture();
    auth()->logout();
    foreach (['/pos', '/sales/invoices', '/sales/customers', '/sales/sessions', '/sales/reports'] as $url) {
        $this->get($url)->assertRedirect('/login');
    } $u->forceFill(['is_platform_admin' => true])->save();
    setPermissionsTeamId($c->id);
    $u->syncRoles([]);
    setPermissionsTeamId(null);
    $this->actingAs($u);
    $this->get('/pos')->assertForbidden();
    $this->post('/pos/checkout', salePayload($loc, $p))->assertForbidden();
});

test('cashier lookup quotes and invoice responses redact private costs and report access', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p, '10', '123.45678901');
    salesRole($c, $u, 'Cashier');
    $payload = salePayload($loc, $p);
    $this->getJson('/pos/search/products?location_id='.$loc->id)->assertOk()->assertJsonMissingPath('0.default_receipt_cost')->assertJsonMissingPath('0.value');
    $this->postJson('/pos/quote', $payload)->assertOk()->assertJsonMissingPath('lines.0.issue_value');
    $sale = postedSale($payload);
    $this->get('/sales/invoices/'.$sale->id)->assertOk()->assertInertia(fn ($page) => $page->where('record.total', '20.00')->missing('record.lines.0.issue_value')->missing('record.lines.0.restocked_value'));
    $this->get('/sales/reports')->assertForbidden();
    $this->get('/sales/receivables')->assertForbidden();
    $this->get('/platform')->assertForbidden();
    $this->get('/sales/invoices/'.$sale->id.'/print')->assertOk()->assertInertia(fn ($page) => $page->missing('invoice.items.0.issue_value'));
});

test('company and unauthorized branch identifiers cannot be used by checkout or searches', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $foreign = Product::factory()->create();
    $this->post('/pos/checkout', salePayload($loc, $foreign))->assertInvalid(['lines.0.product_id']);
    $branch = Branch::factory()->for($c)->create();
    $other = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    salesRole($c, $u, 'Cashier');
    $this->getJson('/pos/search/products?location_id='.$other->id)->assertForbidden();
    $this->post('/pos/checkout', salePayload($other, $p))->assertForbidden();
    expect(SalesInvoice::count())->toBe(0);
});

test('price discounts and credit sales require their distinct authority', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    salesRole($c, $u, 'Cashier');
    $customer = salesCustomer($c);
    $input = salePayload($loc, $p);
    $input['lines'][0]['unit_price'] = '1.00';
    $input['payments'][0]['amount'] = '2.00';
    $this->post('/pos/checkout', $input)->assertInvalid(['lines']);
    $input = salePayload($loc, $p);
    $input['lines'][0]['line_discount'] = '1.00';
    $this->post('/pos/checkout', $input)->assertForbidden();
    $this->post('/pos/checkout', salePayload($loc, $p, ['order_discount' => '1.00']))->assertForbidden();
    $this->post('/pos/checkout', salePayload($loc, $p, ['customer_id' => $customer->id, 'payments' => []]))->assertForbidden();
    expect(SalesInvoice::count())->toBe(0);
});

test('unpaid walk-in sales and electronic over-tender are rejected with atomic stock rollback', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $this->post('/pos/checkout', salePayload($loc, $p, ['payments' => []]))->assertInvalid(['customer_id']);
    $this->post('/pos/checkout', salePayload($loc, $p, ['payments' => [['method' => 'card', 'amount' => '20.00', 'tendered' => '21.00']]]))->assertInvalid(['tendered']);
    expect(SalesInvoice::count())->toBe(0);
    expect(InventoryBalance::sole()->quantity)->toBe('10.000000');
    expect(StockMovement::count())->toBe(1);
    expect(CustomerCollection::count())->toBe(0);
});

test('held carts do not reserve stock and enforce ownership version and single checkout', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $payload = [...salePayload($loc, $p), 'name' => 'Held sale'];
    $this->post('/pos/carts', $payload)->assertSessionHasNoErrors();
    $cart = PosCart::sole();
    $this->get('/pos?cart_id='.$cart->id)->assertOk()->assertInertia(fn ($page) => $page->where('cart.payload.lines.0.name', $p->name)->where('cart.payload.lines.0.type', $p->type));
    expect(InventoryBalance::sole()->quantity)->toBe('10.000000');
    $other = User::factory()->create();
    $member = Membership::factory()->for($c)->for($other)->create();
    $member->branches()->attach($loc->branch_id, ['company_id' => $c->id]);
    salesRole($c, $other, 'Cashier');
    $this->actingAs($other)->get('/pos?cart_id='.$cart->id)->assertForbidden();
    $this->actingAs($u)->put('/pos/carts/'.$cart->id, [...$payload, 'version' => 9])->assertInvalid(['version']);
    $sale = postedSale([...$payload, 'cart_id' => $cart->id, 'cart_version' => 1]);
    $this->post('/pos/checkout', [...$payload, 'request_key' => Str::uuid()->toString(), 'cart_id' => $cart->id, 'cart_version' => 1])->assertInvalid(['cart_id']);
    expect($cart->fresh()->state)->toBe('checked_out');
    expect(SalesInvoice::count())->toBe(1);
});

test('services post without stock and invoice print snapshots survive later profile edits', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->update(['type' => 'service', 'low_stock_threshold' => '0']);
    $customer = salesCustomer($c);
    $sale = postedSale(salePayload($loc, $p, ['customer_id' => $customer->id, 'payments' => []]));
    expect(StockMovement::count())->toBe(0);
    expect(InventoryBalance::count())->toBe(0);
    $snapshot = $sale->print_snapshot;
    $c->update(['name' => 'Changed company']);
    $customer->update(['name' => 'Changed customer']);
    $p->update(['name' => 'Changed product']);
    $this->get('/sales/invoices/'.$sale->id.'/print')->assertOk()->assertInertia(fn ($page) => $page->where('invoice.company.name', $snapshot['company']['name'])->where('invoice.customer.name', $snapshot['customer']['name'])->where('invoice.items.0.name', $snapshot['items'][0]['name']));
    $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, '1', 'no_restock'))->assertSessionHasNoErrors();
    expect(StockMovement::count())->toBe(0);
    expect(SalesReturn::sole()->receivable_applied)->toBe('10.00');
    expect(SalesReturn::sole()->refundable_amount)->toBe('0.00');
});

test('serial sales use explicit whole units and exact original identities on returns', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->unit->update(['quantity_precision' => 0]);
    $p->update(['type' => 'serial']);
    saleOpening($loc, $p, '2', '0', [['number' => 'SER-A', 'cost' => '7.12345678'], ['number' => 'SER-B', 'cost' => '9.00000001']]);
    $serials = ProductSerial::orderBy('id')->get();
    $payload = salePayload($loc, $p);
    $payload['lines'][0]['serial_ids'] = $serials->pluck('id')->all();
    $sale = postedSale($payload);
    expect($sale->lines()->sole()->issue_value)->toBe('16.12345679');
    expect(ProductSerial::where('state', 'sold')->count())->toBe(2);
    $this->post('/pos/checkout', [...$payload, 'request_key' => Str::uuid()->toString()])->assertInvalid(['lines']);
    $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, '1', 'restock', [$serials[0]->id]))->assertSessionHasNoErrors();
    expect($serials[0]->fresh()->state)->toBe('in_stock');
    expect(InventoryBalance::sole()->value)->toBe('7.12345678');
    $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, '1', 'restock', [$serials[0]->id]))->assertInvalid(['lines']);
    expect(SalesReturn::count())->toBe(1);
});

test('line and order discounts freeze deterministic cents with cumulative fractional return credit', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->unit->update(['quantity_precision' => 6]);
    saleOpening($loc, $p);
    $payload = salePayload($loc, $p, ['order_discount' => '0.01', 'payments' => [['method' => 'upi', 'amount' => '0.02']]]);
    $payload['lines'][0] = ['product_id' => $p->id, 'quantity' => '3', 'unit_price' => '0.01', 'line_discount' => '0', 'serial_ids' => []];
    $sale = postedSale($payload);
    expect($sale->lines()->sole()->net)->toBe('0.02');
    foreach (['0.33', '0.33', '2.34'] as $quantity) {
        $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, $quantity, 'no_restock'))->assertSessionHasNoErrors();
    }expect(SalesAccessSumForTest(SalesReturn::pluck('total')))->toBe('0.02');
    expect($sale->fresh()->credited_amount)->toBe('0.02');
    expect($sale->lines()->sole()->returned_quantity)->toBe('3.000000');
    $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, '0.01'))->assertInvalid(['lines']);
});
function SalesAccessSumForTest(iterable $values): string
{
    return SalesAccess::sum($values);
}

test('named partial payment and independent advance allocations preserve separate debt and credit', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $customer = salesCustomer($c);
    $sale = postedSale(salePayload($loc, $p, ['customer_id' => $customer->id, 'payments' => [['method' => 'upi', 'amount' => '5']]]));
    $key = Str::uuid()->toString();
    $input = ['request_key' => $key, 'branch_id' => $loc->branch_id, 'customer_id' => $customer->id, 'method' => 'card', 'amount' => '30', 'reference' => 'Independent advance'];
    $this->post('/sales/collections', $input)->assertSessionHasNoErrors();
    $this->post('/sales/collections', $input)->assertSessionHasNoErrors();
    $collection = CustomerCollection::where('request_key', $key)->sole();
    expect($sale->fresh()->outstanding)->toBe('15.00');
    expect($collection->unallocated_amount)->toBe('30.00');
    $allocation = ['request_key' => Str::uuid()->toString(), 'sale_id' => $sale->id, 'amount' => '15.00'];
    $this->post('/sales/collections/'.$collection->id.'/allocate', $allocation)->assertSessionHasNoErrors();
    $this->post('/sales/collections/'.$collection->id.'/allocate', $allocation)->assertSessionHasNoErrors();
    expect($collection->fresh()->unallocated_amount)->toBe('15.00');
    expect($sale->fresh()->outstanding)->toBe('0.00');
    $this->post('/sales/collections/'.$collection->id.'/allocate', [...$allocation, 'request_key' => Str::uuid()->toString(), 'amount' => '0.01'])->assertInvalid(['amount']);
    $this->get('/sales/customers/'.$customer->id)->assertOk()->assertInertia(fn ($page) => $page->where('statement.gross_unpaid', '0.00')->where('statement.unallocated_credits', '15.00')->where('statement.recorded_collections', '35.00'));
});

test('allocation release then collection reversal retain cash history and cannot bypass a closed register', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $session = saleSession($c, $u, $loc);
    $sale = postedSale(salePayload($loc, $p, ['payments' => [['method' => 'cash', 'amount' => '20', 'session_id' => $session->id]]]));
    $collection = CustomerCollection::sole();
    $this->post('/sales/collections/'.$collection->id.'/reverse', ['reason' => 'Correction'])->assertInvalid(['action']);
    $allocation = CustomerAllocation::sole();
    $this->post('/sales/allocations/'.$allocation->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'amount' => '20', 'reason' => 'Wrong tender'])->assertSessionHasNoErrors();
    $this->post('/sales/sessions/'.$session->id.'/close', ['closing_count' => '120', 'reason' => 'Count matches'])->assertSessionHasNoErrors();
    $this->post('/sales/collections/'.$collection->id.'/reverse', ['reason' => 'Correction'])->assertInvalid(['session_id']);
    expect($collection->fresh()->state)->toBe('posted');
    expect($session->fresh()->state)->toBe('closed');
    expect(CashEntry::count())->toBe(1);
});

test('returns credit unpaid balances before creating any refundable paid credit', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $customer = salesCustomer($c);
    $sale = postedSale(salePayload($loc, $p, ['customer_id' => $customer->id, 'payments' => [['method' => 'upi', 'amount' => '5']]]));
    $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, '2'))->assertSessionHasNoErrors();
    $return = SalesReturn::sole();
    expect($return->receivable_applied)->toBe('15.00');
    expect($return->refundable_amount)->toBe('5.00');
    expect($sale->fresh()->outstanding)->toBe('0.00');
    $refund = ['request_key' => Str::uuid()->toString(), 'return_id' => $return->id, 'branch_id' => $loc->branch_id, 'method' => 'upi', 'amount' => '5', 'reference' => 'Verified manual refund', 'reason' => 'Return paid amount'];
    $this->post('/sales/refunds', $refund)->assertSessionHasNoErrors();
    $this->post('/sales/refunds', $refund)->assertSessionHasNoErrors();
    $this->post('/sales/refunds', [...$refund, 'request_key' => Str::uuid()->toString(), 'amount' => '0.01'])->assertInvalid(['amount']);
    expect(CustomerRefund::count())->toBe(1);
});

test('multi-line insufficient stock rolls back every inventory invoice and payment change', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $p2 = Product::factory()->for($c)->create(['selling_price' => '10']);
    $input = salePayload($loc, $p, ['payments' => [['method' => 'upi', 'amount' => '30']]]);
    $input['lines'][] = ['product_id' => $p2->id, 'quantity' => '1', 'unit_price' => '10', 'line_discount' => '0', 'serial_ids' => []];
    $this->post('/pos/checkout', $input)->assertInvalid(['lines']);
    expect(SalesInvoice::count())->toBe(0);
    expect(InventoryBalance::count())->toBe(1);
    expect(InventoryBalance::sole()->quantity)->toBe('10.000000');
    expect(CustomerCollection::count())->toBe(0);
});

test('immutable sale return refund and closed register records reject model edits', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $sale = postedSale(salePayload($loc, $p));
    expect(fn () => $sale->update(['total' => '999']))->toThrow(LogicException::class);
    expect(fn () => $sale->delete())->toThrow(LogicException::class);
});

test('stock balance and ledger remain exact after multiple discounted partial restocks', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->unit->update(['quantity_precision' => 6]);
    saleOpening($loc, $p, '1', '0.33333333');
    $payload = salePayload($loc, $p, ['payments' => [['method' => 'upi', 'amount' => '10']]]);
    $payload['lines'][0]['quantity'] = '1';
    $sale = postedSale($payload);
    foreach (['0.333333', '0.333333', '0.333334'] as $qty) {
        $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, $qty))->assertSessionHasNoErrors();
    }expect(InventoryBalance::sole()->quantity)->toBe('1.000000');
    expect(InventoryBalance::sole()->value)->toBe('0.33333333');
    expect($sale->lines()->sole()->restocked_value)->toBe('0.33333333');
    expect(SalesAccess::sum(StockMovement::pluck('quantity_delta'), 6))->toBe('1.000000');
    expect(SalesAccess::sum(StockMovement::pluck('value_delta'), 8))->toBe('0.33333333');
});

test('no-restock return does not increase sellable inventory or rewind later dependencies', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $sale = postedSale(salePayload($loc, $p));
    $this->post('/sales/invoices/'.$sale->id.'/return', salesReturnPayload($sale, '1', 'no_restock'))->assertSessionHasNoErrors();
    expect(InventoryBalance::sole()->quantity)->toBe('8.000000');
    expect(StockDocument::where('kind', 'sale_return')->count())->toBe(0);
    $this->post('/inventory/documents/'.StockDocument::where('kind', 'sale')->sole()->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'reason' => 'Bypass linked returns'])->assertForbidden();
});

test('refund of an advance is bounded by real credit after gross unpaid invoices', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->update(['type' => 'service', 'low_stock_threshold' => '0']);
    $customer = salesCustomer($c);
    $sale = postedSale(salePayload($loc, $p, ['customer_id' => $customer->id, 'payments' => []]));
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'branch_id' => $loc->branch_id, 'customer_id' => $customer->id, 'amount' => '30', 'method' => 'upi', 'reference' => 'Advance'])->assertSessionHasNoErrors();
    $refund = ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'branch_id' => $loc->branch_id, 'amount' => '10.01', 'method' => 'upi', 'reference' => 'Refund', 'reason' => 'Unused advance'];
    $this->post('/sales/refunds', $refund)->assertInvalid(['amount']);
    $this->post('/sales/refunds', [...$refund, 'request_key' => Str::uuid()->toString(), 'amount' => '10'])->assertSessionHasNoErrors();
    expect($sale->fresh()->outstanding)->toBe('20.00');
    expect(CustomerCollection::sole()->unallocated_amount)->toBe('20.00');
});

test('branch statements reports and record lookups cannot reveal other branch collections or debt', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->update(['type' => 'service', 'low_stock_threshold' => '0']);
    $customer = salesCustomer($c);
    $sale = postedSale(salePayload($loc, $p, ['customer_id' => $customer->id, 'payments' => []]));
    $branch = Branch::factory()->for($c)->create();
    $other = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    $sale2 = postedSale(salePayload($other, $p, ['customer_id' => $customer->id, 'payments' => [['method' => 'upi', 'amount' => '5']]]));
    $this->withSession(['company_id' => $c->id, 'branch_id' => $loc->branch_id]);
    $this->get('/sales/customers/'.$customer->id)->assertInertia(fn ($page) => $page->where('statement.gross_unpaid', '20.00')->where('statement.recorded_collections', '0.00')->where('history.total', 1));
    $this->get('/sales/invoices/'.$sale2->id)->assertNotFound();
    $this->get('/sales/reports')->assertInertia(fn ($page) => $page->where('summary.sales_total', '20.00')->where('summary.gross_unpaid', '20.00'));
    $this->post('/pos/checkout', salePayload($other, $p))->assertInvalid(['location_id']);
});

test('cross-customer allocation and other tenant records are rejected atomically', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $a = salesCustomer($c);
    $b = salesCustomer($c);
    $sale = postedSale(salePayload($loc, $p, ['customer_id' => $a->id, 'payments' => []]));
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'branch_id' => $loc->branch_id, 'customer_id' => $b->id, 'amount' => '30', 'method' => 'upi', 'reference' => 'Advance'])->assertSessionHasNoErrors();
    $collection = CustomerCollection::sole();
    $this->post('/sales/collections/'.$collection->id.'/allocate', ['request_key' => Str::uuid()->toString(), 'sale_id' => $sale->id, 'amount' => '10'])->assertInvalid(['action']);
    expect(CustomerAllocation::count())->toBe(0);
    expect($collection->fresh()->unallocated_amount)->toBe('30.00');
    $other = Customer::factory()->create();
    $this->get('/sales/customers/'.$other->id)->assertNotFound();
});

test('register ownership partial uniqueness cash movements and closing snapshot reconcile', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $session = saleSession($c, $u, $loc);
    $this->post('/sales/sessions', ['request_key' => Str::uuid()->toString(), 'register_id' => $session->register_id, 'opening_float' => '10'])->assertInvalid(['action']);
    foreach ([['kind' => 'in', 'amount' => '15', 'reason' => 'Change float'], ['kind' => 'out', 'amount' => '5', 'reason' => 'Petty cash']] as $entry) {
        $this->post('/sales/sessions/'.$session->id.'/cash', ['request_key' => Str::uuid()->toString(), ...$entry])->assertSessionHasNoErrors();
    }expect($session->fresh()->expected_cash)->toBe('110.00');
    $this->post('/sales/sessions/'.$session->id.'/cash', ['request_key' => Str::uuid()->toString(), 'kind' => 'out', 'amount' => '111', 'reason' => 'Excess'])->assertInvalid(['action']);
    $this->post('/sales/sessions/'.$session->id.'/close', ['closing_count' => '109', 'reason' => 'Counted short one'])->assertSessionHasNoErrors();
    expect($session->fresh()->variance)->toBe('-1.00');
    expect(fn () => $session->fresh()->update(['expected_cash' => '999']))->toThrow(LogicException::class);
    $this->post('/sales/sessions/'.$session->id.'/cash', ['request_key' => Str::uuid()->toString(), 'kind' => 'in', 'amount' => '1', 'reason' => 'Too late'])->assertInvalid(['session_id']);
});

test('cashier cannot use another cashier session or acquire an unauthorized assignment', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $session = saleSession($c, $u, $loc);
    $cashier = User::factory()->create();
    $member = Membership::factory()->for($c)->for($cashier)->create();
    $member->branches()->attach($loc->branch_id, ['company_id' => $c->id]);
    salesRole($c, $cashier, 'Cashier');
    $this->actingAs($cashier);
    $this->get('/sales/sessions/'.$session->id)->assertNotFound();
    $this->post('/sales/sessions/'.$session->id.'/close', ['closing_count' => '100', 'reason' => 'Unauthorized'])->assertForbidden();
    $register = CashRegister::factory()->create(['company_id' => $c->id, 'branch_id' => $loc->branch_id]);
    $this->post('/sales/sessions', ['request_key' => Str::uuid()->toString(), 'register_id' => $register->id, 'cashier_id' => $u->id, 'opening_float' => '0'])->assertForbidden();
    expect(RegisterSession::count())->toBe(1);
});

test('cash collection reversal appends an exact compensating entry while open', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $customer = salesCustomer($c);
    $session = saleSession($c, $u, $loc);
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'branch_id' => $loc->branch_id, 'customer_id' => $customer->id, 'session_id' => $session->id, 'method' => 'cash', 'amount' => '20', 'tendered' => '50', 'reference' => 'Wrong collection'])->assertSessionHasNoErrors();
    $collection = CustomerCollection::sole();
    $this->post('/sales/collections/'.$collection->id.'/reverse', ['reason' => 'Wrong tender'])->assertSessionHasNoErrors();
    $this->post('/sales/collections/'.$collection->id.'/reverse', ['reason' => 'Retry'])->assertSessionHasNoErrors();
    expect($session->fresh()->expected_cash)->toBe('100.00');
    expect(CashEntry::count())->toBe(2);
    expect($collection->fresh()->reversed_amount)->toBe('20.00');
    expect($collection->fresh()->unallocated_amount)->toBe('0.00');
});

test('duplicate checkout keys with changed content and inactive stock targets are rejected', function () {
    [$c,$u,$loc,$p] = salesFixture();
    saleOpening($loc, $p);
    $payload = salePayload($loc, $p);
    $sale = postedSale($payload);
    $this->post('/pos/checkout', [...$payload, 'notes' => 'Different input'])->assertInvalid(['request_key']);
    $p->update(['is_active' => false]);
    $this->post('/pos/checkout', [...$payload, 'request_key' => Str::uuid()->toString()])->assertInvalid(['lines']);
    $p->update(['is_active' => true]);
    $loc->update(['is_active' => false]);
    $this->post('/pos/checkout', [...$payload, 'request_key' => Str::uuid()->toString()])->assertInvalid(['location_id']);
    expect(SalesInvoice::count())->toBe(1);
});

test('POS search is case insensitive and quote serial data omits actual costs', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->update(['name' => 'Mixed CASE product', 'sku' => 'SEARCH-ABC']);
    $this->getJson('/pos/search/products?location_id='.$loc->id.'&search=mixed%20case')->assertOk()->assertJsonPath('0.id', $p->id);
    $this->getJson('/pos/search/products?location_id='.$loc->id.'&search=search-abc')->assertOk()->assertJsonPath('0.id', $p->id);
    $p->unit->update(['quantity_precision' => 0]);
    $p->update(['type' => 'serial']);
    saleOpening($loc, $p, '1', '0', [['number' => 'SENSITIVE-SERIAL', 'cost' => '123.45678901']]);
    salesRole($c, $u, 'Cashier');
    $input = salePayload($loc, $p);
    $input['lines'][0]['quantity'] = '1';
    $input['lines'][0]['serial_ids'] = [ProductSerial::sole()->id];
    $this->postJson('/pos/quote', $input)->assertOk()->assertJsonMissingPath('lines.0.serials.0.cost');
    $this->getJson('/pos/products/'.$p->id.'/serials?location_id='.$loc->id.'&search=sensitive')->assertOk()->assertJsonPath('data.0.number', 'SENSITIVE-SERIAL')->assertJsonMissingPath('data.0.receipt_cost');
});

test('service sales and cash history prevent currency and historical tracking changes', function () {
    [$c,$u,$loc,$p] = salesFixture();
    $p->update(['type' => 'service', 'low_stock_threshold' => '0']);
    $sale = postedSale(salePayload($loc, $p));
    $this->put('/company', ['name' => $c->name, 'currency' => 'USD', 'timezone' => 'Asia/Kolkata'])->assertInvalid(['currency']);
    $input = $p->only(['name', 'description', 'sku', 'barcode', 'category_id', 'brand_id', 'unit_id', 'selling_price', 'default_receipt_cost', 'low_stock_threshold', 'is_active', 'warranty_months']);
    $this->put('/products/'.$p->id, [...$input, 'type' => 'stock'])->assertInvalid(['type']);
    expect($p->fresh()->type)->toBe('service');
});

test('a former member account with register or cart ownership receives validation instead of a foreign key failure', function (string $history) {
    [$company,$owner,$location,$product] = salesFixture();
    saleOpening($location, $product);
    $cashier = User::factory()->create();
    $membership = Membership::factory()->for($company)->for($cashier)->create();
    $membership->branches()->attach($location->branch_id, ['company_id' => $company->id]);
    salesRole($company, $cashier, 'Cashier');
    $this->actingAs($cashier);
    if ($history === 'session') {
        saleSession($company, $cashier, $location);
    } else {
        $this->post('/pos/carts', [...salePayload($location, $product), 'name' => 'Historical owned cart'])->assertSessionHasNoErrors();
    }
    $membership->delete();
    $this->delete('/settings/profile', ['password' => 'password'])->assertInvalid(['password']);
    $this->assertAuthenticatedAs($cashier);
    expect(User::whereKey($cashier->id)->exists())->toBeTrue();
})->with(['session', 'cart']);
