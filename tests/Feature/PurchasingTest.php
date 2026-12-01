<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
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
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});

function purchasingFixture(): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    $membership = Membership::factory()->for($company)->for($user)->create();
    $branch = Branch::factory()->for($company)->create();
    $location = StockLocation::factory()->for($branch)->create(['company_id' => $company->id]);
    $membership->branches()->attach($branch, ['company_id' => $company->id]);
    $supplier = Supplier::factory()->create(['company_id' => $company->id]);
    $product = Product::factory()->for($company)->create();
    setPermissionsTeamId($company->id);
    $user->assignRole(Role::where('company_id', $company->id)->where('name', 'Owner')->sole());
    setPermissionsTeamId(null);
    test()->actingAs($user)->withSession(['company_id' => $company->id]);

    return [$company, $user, $location, $supplier, $product];
}
function purchaseOrderPayload(StockLocation $location, Supplier $supplier, Product $product, string $quantity = '10', string $cost = '2'): array
{
    return ['request_key' => Str::uuid()->toString(), 'supplier_id' => $supplier->id, 'location_id' => $location->id, 'reference' => 'PO-'.Str::ulid(), 'order_date' => now()->toDateString(), 'expected_date' => now()->addDays(7)->toDateString(), 'notes' => 'Test order', 'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $cost]]];
}
function createPurchaseOrder(array $data): PurchaseOrder
{
    test()->post('/purchasing/orders', $data)->assertSessionHasNoErrors()->assertRedirect();

    return PurchaseOrder::where('request_key', $data['request_key'])->sole();
}
function confirmedOrder(array $data): PurchaseOrder
{
    $o = createPurchaseOrder($data);
    test()->post('/purchasing/orders/'.$o->id.'/confirm')->assertSessionHasNoErrors();

    return $o->fresh();
}
function receivePurchase(PurchaseOrder $order, string $quantity = '4', ?string $cost = '2', array $serials = []): StockDocument
{
    $key = Str::uuid()->toString();
    test()->post('/purchasing/receipts', ['request_key' => $key, 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Received and inspected', 'lines' => [['purchase_order_line_id' => $order->lines()->first()->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'serials' => $serials]]])->assertSessionHasNoErrors();
    $d = StockDocument::where('request_key', $key)->sole();
    test()->post('/purchasing/receipts/'.$d->id.'/post')->assertSessionHasNoErrors();

    return $d->fresh();
}
function purchaseBill(ReceiptPortion $portion, string $quantity = '1'): SupplierBill
{
    $key = Str::uuid()->toString();
    test()->post('/purchasing/bills', ['request_key' => $key, 'purchase_order_id' => $portion->purchase_order_id, 'reference' => 'INV-'.Str::ulid(), 'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(), 'lines' => [['receipt_portion_id' => $portion->id, 'quantity' => $quantity, 'unit_cost' => $portion->unit_cost]]])->assertSessionHasNoErrors();
    $bill = SupplierBill::where('request_key', $key)->sole();
    test()->post('/purchasing/bills/'.$bill->id.'/post')->assertSessionHasNoErrors();

    return $bill->fresh();
}

test('purchase confirmation partial receipts update the existing stock ledger without creating payables', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    $a = receivePurchase($order, '4', '2.12345678');
    $b = receivePurchase($order, '6', '3.00000001');
    expect($order->lines()->sole()->received_quantity)->toBe('10.000000');
    expect(InventoryBalance::sole()->quantity)->toBe('10.000000');
    expect(InventoryBalance::sole()->value)->toBe('26.49382718');
    expect($a->kind)->toBe('purchase');
    expect(StockMovement::count())->toBe(2);
    expect(SupplierBill::count())->toBe(0);
    expect(SupplierPayment::count())->toBe(0);
    $this->post('/purchasing/receipts/'.$b->id.'/post')->assertSessionHasNoErrors();
    expect(StockMovement::count())->toBe(2);
});

test('partial supplier billing carries cent rounding and blocks reversal until bills are voided', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product, '3', '0.005'));
    $receipt = receivePurchase($order, '3', '0.005');
    $portion = ReceiptPortion::sole();
    $a = purchaseBill($portion);
    $b = purchaseBill($portion);
    $c = purchaseBill($portion);
    expect([$a->total, $b->total, $c->total])->toBe(['0.01', '0.00', '0.01']);
    expect(InventoryBalance::sole()->value)->toBe('0.01500000');
    $reverse = ['reason' => 'Wrong receipt', 'request_key' => Str::uuid()->toString()];
    $this->post('/purchasing/receipts/'.$receipt->id.'/reverse', $reverse)->assertInvalid(['action']);
    foreach ([$a, $b, $c] as $bill) {
        $this->post('/purchasing/bills/'.$bill->id.'/void', ['reason' => 'Cancel bill'])->assertSessionHasNoErrors();
    }
    $this->post('/purchasing/receipts/'.$receipt->id.'/reverse', $reverse)->assertSessionHasNoErrors();
    expect(InventoryBalance::sole()->quantity)->toBe('0.000000');
    expect($order->lines()->sole()->received_quantity)->toBe('0.000000');
});

test('manual supplier advances allocate reverse and void independently of inventory', function () {
    [$company,$user,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $bill = purchaseBill(ReceiptPortion::sole(), '4');
    $key = Str::uuid()->toString();
    $this->post('/purchasing/payments', ['request_key' => $key, 'supplier_id' => $supplier->id, 'branch_id' => $loc->branch_id, 'payment_date' => now()->toDateString(), 'amount' => '20.00', 'method' => 'bank', 'reference' => 'Manual bank record', 'notes' => 'Not provider verified'])->assertSessionHasNoErrors();
    $payment = SupplierPayment::sole();
    $this->post('/purchasing/payments/'.$payment->id.'/post')->assertSessionHasNoErrors();
    $allocation = ['request_key' => Str::uuid()->toString(), 'supplier_bill_id' => $bill->id, 'amount' => '5.00'];
    $this->post('/purchasing/payments/'.$payment->id.'/allocate', $allocation)->assertSessionHasNoErrors();
    $this->post('/purchasing/payments/'.$payment->id.'/allocate', $allocation)->assertSessionHasNoErrors();
    expect(SupplierAllocation::count())->toBe(1);
    $this->get('/purchasing/payments/'.$payment->id)->assertInertia(fn ($p) => $p->where('record.allocated', '5.00')->where('record.unallocated_credit', '15.00'));
    $this->post('/purchasing/payments/'.$payment->id.'/void', ['reason' => 'Mistake'])->assertInvalid(['action']);
    $this->post('/purchasing/bills/'.$bill->id.'/void', ['reason' => 'Mistake'])->assertInvalid(['action']);
    $this->post('/purchasing/allocations/'.SupplierAllocation::sole()->id.'/reverse', ['reason' => 'Unallocate'])->assertSessionHasNoErrors();
    $this->post('/purchasing/payments/'.$payment->id.'/void', ['reason' => 'Correct record'])->assertSessionHasNoErrors();
    expect(StockMovement::count())->toBe(1);
});

test('partial billing rounds from the eight decimal receipt valuation boundary', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product, '0.333333', '0.01500001'));
    receivePurchase($order, '0.333333', '0.01500001');
    expect(InventoryBalance::sole()->value)->toBe('0.00500000');
    $bill = purchaseBill(ReceiptPortion::sole(), '0.333333');
    expect($bill->total)->toBe('0.01');
});

test('order drafts are editable with version checks while confirmed commercial lines are immutable', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $data = purchaseOrderPayload($loc, $supplier, $product);
    $order = createPurchaseOrder($data);
    $this->post('/purchasing/orders', $data)->assertSessionHasNoErrors();
    expect(PurchaseOrder::count())->toBe(1);
    $this->put('/purchasing/orders/'.$order->id, [...$data, 'version' => 1, 'notes' => 'Updated'])->assertSessionHasNoErrors();
    expect($order->fresh()->version)->toBe(2);
    $this->put('/purchasing/orders/'.$order->id, [...$data, 'version' => 1])->assertInvalid(['version']);
    $this->post('/purchasing/orders/'.$order->id.'/confirm')->assertSessionHasNoErrors();
    $this->put('/purchasing/orders/'.$order->id, [...$data, 'version' => 2])->assertInvalid(['action']);
    $this->delete('/purchasing/orders/'.$order->id)->assertStatus(405);
    expect(fn () => $order->fresh()->update(['total' => '0.00']))->toThrow(LogicException::class);
});

test('order cancellation and closure preserve received history and prevent future receipts', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $this->post('/purchasing/orders/'.$order->id.'/cancel', ['reason' => 'Cancel'])->assertInvalid(['action']);
    $this->post('/purchasing/orders/'.$order->id.'/close', ['reason' => 'Supplier cannot deliver remainder'])->assertSessionHasNoErrors();
    $key = Str::uuid()->toString();
    $this->post('/purchasing/receipts', ['request_key' => $key, 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Late receipt', 'lines' => [['purchase_order_line_id' => $order->lines()->sole()->id, 'quantity' => '1', 'unit_cost' => '2', 'serials' => []]]])->assertInvalid(['action']);
    expect($order->fresh()->state)->toBe('closed');
    expect($order->lines()->sole()->received_quantity)->toBe('4.000000');
    $other = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    $this->post('/purchasing/orders/'.$other->id.'/cancel', ['reason' => 'No supply'])->assertSessionHasNoErrors();
    expect($other->fresh()->state)->toBe('cancelled');
});

test('over receipts are rejected atomically and later inventory movements block reversal', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    $receipt = receivePurchase($order, '8');
    $key = Str::uuid()->toString();
    $data = ['request_key' => $key, 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Excess delivery', 'lines' => [['purchase_order_line_id' => $order->lines()->sole()->id, 'quantity' => '3', 'unit_cost' => '2', 'serials' => []]]];
    $this->post('/purchasing/receipts', $data)->assertSessionHasNoErrors();
    $excess = StockDocument::where('request_key', $key)->sole();
    $this->post('/purchasing/receipts/'.$excess->id.'/post')->assertInvalid(['lines']);
    expect(InventoryBalance::sole()->quantity)->toBe('8.000000');
    expect(StockMovement::count())->toBe(1);
    $adjust = ['request_key' => Str::uuid()->toString(), 'kind' => 'negative', 'location_id' => $loc->id, 'effective_date' => now()->toDateString(), 'reason' => 'Count correction', 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'serials' => []]]];
    $this->post('/inventory/documents', $adjust)->assertSessionHasNoErrors();
    $d = StockDocument::where('request_key', $adjust['request_key'])->sole();
    $this->post('/inventory/documents/'.$d->id.'/post')->assertSessionHasNoErrors();
    $this->post('/purchasing/receipts/'.$receipt->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'reason' => 'Undo'])->assertInvalid(['action']);
    expect($order->lines()->sole()->received_quantity)->toBe('8.000000');
});

test('serial purchase receipts retain actual per-identity costs for partial bills', function () {
    [$c,$u,$loc,$supplier,$unused] = purchasingFixture();
    $product = Product::factory()->for($c)->serial()->create();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product, '2', '100'));
    receivePurchase($order, '2', null, [['number' => ' laptop-a ', 'cost' => '90.12345678'], ['number' => 'LAPTOP-B', 'cost' => '110.87654322']]);
    expect(ReceiptPortion::count())->toBe(2);
    expect(InventoryBalance::sole()->value)->toBe('201.00000000');
    $bill = purchaseBill(ReceiptPortion::where('serial_number', 'LAPTOP-A')->sole());
    expect($bill->total)->toBe('90.12');
    $this->assertDatabaseHas('product_serials', ['number' => 'LAPTOP-A', 'state' => 'in_stock']);
});

test('bill reference uniqueness price differences and overbilling return explicit errors', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $p = ReceiptPortion::sole();
    $data = ['request_key' => Str::uuid()->toString(), 'purchase_order_id' => $order->id, 'reference' => 'vendor  001', 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'lines' => [['receipt_portion_id' => $p->id, 'quantity' => '3', 'unit_cost' => '2']]];
    $this->post('/purchasing/bills', $data)->assertSessionHasNoErrors();
    $this->post('/purchasing/bills', $data)->assertSessionHasNoErrors();
    expect(SupplierBill::count())->toBe(1);
    $this->post('/purchasing/bills', [...$data, 'request_key' => Str::uuid()->toString(), 'reference' => ' VENDOR 001 '])->assertInvalid(['reference']);
    $this->post('/purchasing/bills', [...$data, 'request_key' => Str::uuid()->toString(), 'reference' => 'DIFFERENT', 'lines' => [['receipt_portion_id' => $p->id, 'quantity' => '1', 'unit_cost' => '999']]])->assertInvalid(['lines']);
    $bill = SupplierBill::sole();
    $this->post('/purchasing/bills/'.$bill->id.'/post')->assertSessionHasNoErrors();
    $this->post('/purchasing/bills', [...$data, 'request_key' => Str::uuid()->toString(), 'reference' => 'OVER'])->assertInvalid(['lines']);
    expect(fn () => $bill->fresh()->update(['total' => '999.00']))->toThrow(LogicException::class);
    expect(StockMovement::count())->toBe(1);
});

test('guests and company platform-only users cannot enter purchasing', function () {
    $this->get('/purchasing/orders')->assertRedirect('/login');
    $u = User::factory()->create(['is_platform_admin' => true]);
    $this->actingAs($u)->get('/purchasing/suppliers')->assertForbidden();
});

test('company and branch isolation protects records financial reports and allocation identifiers', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $bill = purchaseBill(ReceiptPortion::sole(), '4');
    $foreign = Supplier::factory()->create();
    $this->get('/purchasing/suppliers/'.$foreign->id)->assertNotFound();
    $this->post('/purchasing/orders', [...purchaseOrderPayload($loc, $supplier, $product), 'supplier_id' => $foreign->id])->assertInvalid(['supplier_id']);
    $foreignProduct = Product::factory()->create();
    $data = purchaseOrderPayload($loc, $supplier, $product);
    $data['lines'][0]['product_id'] = $foreignProduct->id;
    $this->post('/purchasing/orders', $data)->assertInvalid(['lines.0.product_id']);
    $otherBranch = Branch::factory()->for($c)->create();
    $otherLoc = StockLocation::factory()->create(['company_id' => $c->id, 'branch_id' => $otherBranch->id]);
    $hiddenOrder = confirmedOrder(purchaseOrderPayload($otherLoc, $supplier, $product));
    $receipt = receivePurchase($hiddenOrder, '2');
    $hiddenBill = purchaseBill(ReceiptPortion::where('document_id', $receipt->id)->sole(), '2');
    $role = Role::create(['company_id' => $c->id, 'name' => 'Branch finance', 'guard_name' => 'web']);
    $role->syncPermissions(['suppliers.view', 'purchases.view', 'supplier-bills.view', 'supplier-payments.view', 'payables.view']);
    setPermissionsTeamId($c->id);
    $u->syncRoles([$role]);
    setPermissionsTeamId(null);
    $this->get('/purchasing/bills/'.$hiddenBill->id)->assertForbidden();
    $this->get('/purchasing/orders/'.$hiddenOrder->id)->assertForbidden();
    $this->get('/purchasing/suppliers/'.$supplier->id)->assertInertia(fn ($p) => $p->where('related.statement.gross_unpaid', '8.00')->has('related.statement.bills', 1));
    $this->get('/purchasing/payables')->assertInertia(fn ($p) => $p->has('records.data', 1)->where('records.data.0.id', $bill->id));
});

test('supplier financial data and actual costs are absent without their explicit view permissions', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product, '10', '98765.4321'));
    $receipt = receivePurchase($order, '4', '98765.4321');
    purchaseBill(ReceiptPortion::sole());
    $role = Role::create(['company_id' => $c->id, 'name' => 'Receiving without valuation', 'guard_name' => 'web']);
    $role->syncPermissions(['suppliers.view', 'purchases.view', 'inventory.view']);
    setPermissionsTeamId($c->id);
    $u->syncRoles([$role]);
    setPermissionsTeamId(null);
    $this->get('/purchasing/orders/'.$order->id)->assertInertia(fn ($p) => $p->missing('record.total')->missing('record.lines.0.unit_cost')->missing('record.lines.0.amount')->missing('related.bills'));
    $this->get('/purchasing/receipts/'.$receipt->id)->assertInertia(fn ($p) => $p->missing('record.value_change')->missing('record.lines.0.unit_cost')->missing('record.lines.0.value_change'));
    $this->get('/purchasing/suppliers/'.$supplier->id)->assertInertia(fn ($p) => $p->missing('related.statement'));
    foreach (['bills', 'payments', 'payables'] as $section) {
        $this->get('/purchasing/'.$section)->assertForbidden();
    }
    $this->post('/purchasing/receipts/'.$receipt->id.'/post')->assertForbidden();
    foreach (AuditLog::where('event', 'like', 'purchasing.%')->get() as $audit) {
        expect(json_encode($audit->changes))->not->toContain('98765');
    }
});

test('supplier deactivation retains references and blocks receipt posting', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    $this->put('/purchasing/suppliers/'.$supplier->id, ['code' => $supplier->code, 'name' => $supplier->name, 'is_active' => false])->assertSessionHasNoErrors();
    $this->delete('/purchasing/suppliers/'.$supplier->id)->assertStatus(405);
    $key = Str::uuid()->toString();
    $this->post('/purchasing/receipts', ['request_key' => $key, 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Delivery', 'lines' => [['purchase_order_line_id' => $order->lines()->sole()->id, 'quantity' => '1', 'unit_cost' => '2', 'serials' => []]]])->assertSessionHasNoErrors();
    $this->post('/purchasing/receipts/'.StockDocument::where('request_key', $key)->sole()->id.'/post')->assertInvalid(['action']);
    expect(StockMovement::count())->toBe(0);
});

test('a failing multi-line receipt rolls back stock serials received quantities and audit together', function () {
    [$c,$u,$loc,$supplier,$first] = purchasingFixture();
    $second = Product::factory()->for($c)->serial()->create();
    $payload = purchaseOrderPayload($loc, $supplier, $first, '2');
    $payload['lines'][] = ['product_id' => $second->id, 'quantity' => '2', 'unit_cost' => '3'];
    $order = confirmedOrder($payload);
    $key = Str::uuid()->toString();
    $lines = $order->lines()->orderBy('product_id')->get();
    $data = ['request_key' => $key, 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Counted delivery', 'lines' => [['purchase_order_line_id' => $lines[0]->id, 'quantity' => '2', 'unit_cost' => '2', 'serials' => []], ['purchase_order_line_id' => $lines[1]->id, 'quantity' => '2', 'serials' => [['number' => 'DUP', 'cost' => '3'], ['number' => 'dup', 'cost' => '3']]]]];
    $this->post('/purchasing/receipts', $data)->assertInvalid(['lines']);
    expect(StockDocument::count())->toBe(0);
    $data['lines'][1]['serials'][1]['number'] = 'VALID';
    $this->post('/purchasing/receipts', $data)->assertSessionHasNoErrors();
    $receipt = StockDocument::where('request_key', $key)->sole();
    $second->update(['is_active' => false]);
    $before = AuditLog::count();
    $this->post('/purchasing/receipts/'.$receipt->id.'/post')->assertInvalid(['lines']);
    expect(StockMovement::count())->toBe(0);
    expect(InventoryBalance::count())->toBe(0);
    expect(ProductSerial::count())->toBe(0);
    expect(AuditLog::count())->toBe($before);
    expect($order->lines()->pluck('received_quantity')->all())->toBe(['0.000000', '0.000000']);
});

test('payment over-allocation cross-supplier and cross-branch grants are refused without partial records', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $bill = purchaseBill(ReceiptPortion::sole(), '4');
    $payment = SupplierPayment::factory()->create(['company_id' => $c->id, 'supplier_id' => $supplier->id, 'branch_id' => $loc->branch_id, 'amount' => '5.00', 'state' => 'posted']);
    $data = ['request_key' => Str::uuid()->toString(), 'supplier_bill_id' => $bill->id, 'amount' => '6.00'];
    $this->post('/purchasing/payments/'.$payment->id.'/allocate', $data)->assertInvalid(['amount']);
    $otherSupplier = Supplier::factory()->create(['company_id' => $c->id]);
    $foreignPayment = SupplierPayment::factory()->create(['company_id' => $c->id, 'supplier_id' => $otherSupplier->id, 'branch_id' => $loc->branch_id, 'state' => 'posted']);
    $this->post('/purchasing/payments/'.$foreignPayment->id.'/allocate', [...$data, 'amount' => '1.00'])->assertInvalid(['action']);
    $branch = Branch::factory()->for($c)->create();
    $branchPayment = SupplierPayment::factory()->create(['company_id' => $c->id, 'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'state' => 'posted']);
    $this->post('/purchasing/payments/'.$branchPayment->id.'/allocate', [...$data, 'amount' => '1.00'])->assertInvalid(['action']);
    $this->post('/purchasing/payments/'.$payment->id.'/allocate', [...$data, 'amount' => '5.00'])->assertSessionHasNoErrors();
    $this->post('/purchasing/payments/'.$payment->id.'/allocate', [...$data, 'amount' => '4.00'])->assertInvalid(['request_key']);
    $this->post('/purchasing/payments/'.$payment->id.'/allocate', [...$data, 'request_key' => Str::uuid()->toString(), 'amount' => '0.01'])->assertInvalid(['amount']);
    expect(SupplierAllocation::count())->toBe(1);
});

test('supplier profiles normalize codes validate contacts and never accept opening balances', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $data = ['code' => ' vendor-1 ', 'name' => 'Supplier example', 'is_active' => true, 'email' => 'vendor@example.test'];
    $this->post('/purchasing/suppliers', $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('suppliers', ['company_id' => $c->id, 'code' => 'VENDOR-1']);
    $this->post('/purchasing/suppliers', $data)->assertInvalid(['code']);
    $this->post('/purchasing/suppliers', [...$data, 'code' => 'OTHER', 'opening_balance' => '100.00'])->assertInvalid(['opening_balance']);
    $this->put('/purchasing/suppliers/'.$supplier->id, [...$data, 'code' => 'THIRD', 'email' => 'bad-address'])->assertInvalid(['email']);
});

test('bill quantities are revalidated at posting when competing drafts claimed the same receipt', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $portion = ReceiptPortion::sole();
    $ids = [];
    foreach (['A', 'B'] as $reference) {
        $key = Str::uuid()->toString();
        $this->post('/purchasing/bills', ['request_key' => $key, 'purchase_order_id' => $order->id, 'reference' => $reference, 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'lines' => [['receipt_portion_id' => $portion->id, 'quantity' => '3', 'unit_cost' => '2']]])->assertSessionHasNoErrors();
        $ids[] = SupplierBill::where('request_key', $key)->sole()->id;
    }
    $this->post('/purchasing/bills/'.$ids[0].'/post')->assertSessionHasNoErrors();
    $this->post('/purchasing/bills/'.$ids[1].'/post')->assertInvalid(['lines']);
    expect(SupplierBill::where('state', 'posted')->count())->toBe(1);
    expect(InventoryBalance::sole()->quantity)->toBe('4.000000');
});

test('owner selected-branch statements and overdue views exclude other branch financial records', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    receivePurchase($order);
    $bill = purchaseBill(ReceiptPortion::sole(), '4');
    $branch = Branch::factory()->for($c)->create();
    SupplierPayment::factory()->create(['company_id' => $c->id, 'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'state' => 'posted', 'amount' => '999.00']);
    $this->withSession(['company_id' => $c->id, 'branch_id' => $loc->branch_id])->get('/purchasing/suppliers/'.$supplier->id)->assertInertia(fn ($p) => $p->where('related.statement.recorded_payments', '0.00')->where('related.statement.unallocated_credits', '0.00')->where('related.statement.gross_unpaid', '8.00'));
    $this->get('/purchasing/payables?status=due')->assertInertia(fn ($p) => $p->has('records.data', 0));
    $this->get('/purchasing/payables?status=overdue')->assertInertia(fn ($p) => $p->has('records.data', 0));
});

test('purchasing freezes company currency and confirmed product tracking before any stock exists', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product));
    $this->put('/company', ['name' => $c->name, 'currency' => 'USD', 'timezone' => 'UTC'])->assertInvalid(['currency']);
    $data = ['name' => $product->name, 'sku' => $product->sku, 'type' => 'service', 'category_id' => $product->category_id, 'brand_id' => $product->brand_id, 'unit_id' => $product->unit_id, 'selling_price' => '25.00', 'low_stock_threshold' => '0', 'is_active' => true];
    $this->put('/products/'.$product->id, $data)->assertInvalid(['type']);
    $unit = $product->unit;
    $this->put('/catalog/units/'.$unit->id, ['name' => $unit->name, 'code' => $unit->code, 'quantity_precision' => 0, 'is_active' => true])->assertInvalid(['quantity_precision']);
    $this->get('/products/'.$product->id.'/edit')->assertInertia(fn ($p) => $p->where('product.has_history', true));
});

test('voided partial bills release quantities and residual rounding for rebilling without stock changes', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product, '3', '0.005'));
    receivePurchase($order, '3', '0.005');
    $portion = ReceiptPortion::sole();
    $a = purchaseBill($portion);
    $b = purchaseBill($portion);
    $d = purchaseBill($portion);
    $this->post('/purchasing/bills/'.$a->id.'/void', ['reason' => 'Duplicate partial invoice'])->assertSessionHasNoErrors();
    $replacement = purchaseBill($portion);
    expect($replacement->total)->toBe('0.01');
    expect(PurchasingService::sum(SupplierBill::where('state', 'posted')->pluck('total')))->toBe('0.02');
    expect(StockMovement::count())->toBe(1);
    expect(InventoryBalance::sole()->value)->toBe('0.01500000');
});

test('confirmation revalidates unit precision if a draft product unit changed', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    $order = createPurchaseOrder(purchaseOrderPayload($loc, $supplier, $product, '0.5', '2'));
    $product->unit->update(['quantity_precision' => 0]);
    $this->post('/purchasing/orders/'.$order->id.'/confirm')->assertInvalid(['lines']);
    expect($order->fresh()->state)->toBe('draft');
});

test('reversed purchase serials require explicit correction authority and never create a second identity', function () {
    [$c,$u,$loc,$supplier,$unused] = purchasingFixture();
    $product = Product::factory()->for($c)->serial()->create();
    $order = confirmedOrder(purchaseOrderPayload($loc, $supplier, $product, '1', '5'));
    $receipt = receivePurchase($order, '1', null, [['number' => 'REUSE-A', 'cost' => '5']]);
    $reversal = ['request_key' => Str::uuid()->toString(), 'reason' => 'Correct receipt cost'];
    $this->post('/purchasing/receipts/'.$receipt->id.'/reverse', $reversal)->assertSessionHasNoErrors();
    $this->post('/purchasing/receipts/'.$receipt->id.'/reverse', $reversal)->assertSessionHasNoErrors();
    expect(StockMovement::count())->toBe(2);
    expect($order->lines()->sole()->received_quantity)->toBe('0.000000');
    $data = ['request_key' => Str::uuid()->toString(), 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Explicit serial correction', 'lines' => [['purchase_order_line_id' => $order->lines()->sole()->id, 'quantity' => '1', 'serials' => [['number' => 'REUSE-A', 'cost' => '7']]]]];
    $this->post('/purchasing/receipts', $data)->assertSessionHasNoErrors();
    $draft = StockDocument::where('request_key', $data['request_key'])->sole();
    $this->post('/purchasing/receipts/'.$draft->id.'/post')->assertInvalid(['lines']);
    $role = Role::create(['company_id' => $c->id, 'name' => 'Receipt operator', 'guard_name' => 'web']);
    $role->syncPermissions(['purchases.view', 'receipts.create', 'receipts.post', 'inventory.view', 'products.view', 'products.view_cost', 'inventory.view_valuation']);
    setPermissionsTeamId($c->id);
    $u->syncRoles([$role]);
    setPermissionsTeamId(null);
    $data['request_key'] = Str::uuid()->toString();
    $data['lines'][0]['restore_reversed_serials'] = true;
    $this->post('/purchasing/receipts', $data)->assertForbidden();
    setPermissionsTeamId($c->id);
    $u->syncRoles([Role::where('company_id', $c->id)->where('name', 'Owner')->sole()]);
    setPermissionsTeamId(null);
    $this->post('/purchasing/receipts', $data)->assertSessionHasNoErrors();
    $correction = StockDocument::where('request_key', $data['request_key'])->sole();
    $this->post('/purchasing/receipts/'.$correction->id.'/post')->assertSessionHasNoErrors();
    expect(ProductSerial::count())->toBe(1);
    expect(ProductSerial::sole()->receipt_cost)->toBe('7.00000000');
    expect(InventoryBalance::sole()->value)->toBe('7.00000000');
    expect($order->lines()->sole()->received_quantity)->toBe('1.000000');
});

test('schema rollback refuses to discard retained purchasing history', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    createPurchaseOrder(purchaseOrderPayload($loc, $supplier, $product));
    $migration = require database_path('migrations/2026_11_18_094831_create_purchasing_and_payables_tables.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Purchasing history exists');
    expect(PurchaseOrder::count())->toBe(1);
    expect(Supplier::count())->toBe(1);
});

test('unreceived purchase history retains its location and supplier references', function () {
    [$c,$u,$loc,$supplier,$product] = purchasingFixture();
    createPurchaseOrder(purchaseOrderPayload($loc, $supplier, $product));
    $this->delete('/locations/'.$loc->id)->assertInvalid(['action']);
    $this->assertDatabaseHas('stock_locations', ['id' => $loc->id]);
    $this->delete('/purchasing/suppliers/'.$supplier->id)->assertStatus(405);
    $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
});

test('partial billing reconciles half-cent residuals across different portions of the same receipt', function () {
    [$c,$u,$loc,$supplier,$first] = purchasingFixture();
    $second = Product::factory()->for($c)->create();
    $data = purchaseOrderPayload($loc, $supplier, $first, '1', '0.005');
    $data['lines'][] = ['product_id' => $second->id, 'quantity' => '1', 'unit_cost' => '0.005'];
    $order = confirmedOrder($data);
    $key = Str::uuid()->toString();
    $this->post('/purchasing/receipts', ['request_key' => $key, 'purchase_order_id' => $order->id, 'effective_date' => now()->toDateString(), 'reason' => 'Two low-value lines', 'lines' => $order->lines->map(fn ($l) => ['purchase_order_line_id' => $l->id, 'quantity' => '1', 'unit_cost' => '0.005', 'serials' => []])->all()])->assertSessionHasNoErrors();
    $receipt = StockDocument::where('request_key', $key)->sole();
    $this->post('/purchasing/receipts/'.$receipt->id.'/post')->assertSessionHasNoErrors();
    $portions = ReceiptPortion::where('document_id', $receipt->id)->orderBy('id')->get();
    $a = purchaseBill($portions[0]);
    $b = purchaseBill($portions[1]);
    expect([$a->total, $b->total])->toBe(['0.01', '0.00']);
    expect(PurchasingService::sum(SupplierBill::where('state', 'posted')->pluck('total')))->toBe('0.01');
    expect(PurchasingService::sum(InventoryBalance::pluck('value')))->toBe('0.01000000');
});

test('ordinary receipt quantities can be fractionally billed across several invoices', function () {
    [$company, $user, $location, $supplier, $product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($location, $supplier, $product, '1.500003', '1.11111111'));
    receivePurchase($order, '1.500003', '1.11111111');
    $portion = ReceiptPortion::sole();
    $first = purchaseBill($portion, '0.500001');
    $second = purchaseBill($portion, '0.500001');
    $third = purchaseBill($portion, '0.500001');
    expect([$first->total, $second->total, $third->total])->toBe(['0.56', '0.55', '0.56']);
    expect($first->lines()->sole()->quantity)->toBe('0.500001');
    expect(InventoryBalance::sole()->value)->toBe('1.66667000');
    expect(StockMovement::count())->toBe(1);
    $this->post('/purchasing/bills', [
        'request_key' => Str::uuid()->toString(), 'purchase_order_id' => $order->id, 'reference' => 'OVER-FRACTION',
        'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
        'lines' => [['receipt_portion_id' => $portion->id, 'quantity' => '0.000001', 'unit_cost' => '1.11111111']],
    ])->assertInvalid(['lines']);
    expect(SupplierBill::count())->toBe(3);
});

test('bill drafts can be corrected without losing invoice identity and reject stale or posted edits', function () {
    [$company, $user, $location, $supplier, $product] = purchasingFixture();
    $order = confirmedOrder(purchaseOrderPayload($location, $supplier, $product));
    receivePurchase($order);
    $portion = ReceiptPortion::sole();
    $data = ['request_key' => Str::uuid()->toString(), 'purchase_order_id' => $order->id, 'reference' => 'CORRECTABLE-INVOICE', 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'lines' => [['receipt_portion_id' => $portion->id, 'quantity' => '1', 'unit_cost' => '2']]];
    $this->post('/purchasing/bills', $data)->assertSessionHasNoErrors();
    $bill = SupplierBill::sole();
    $token = app(PurchasingService::class)->billEditToken($bill);
    $this->get('/purchasing/bills/'.$bill->id.'/edit')->assertInertia(fn ($page) => $page->where('record.edit_token', $token)->where('record.lines.0.receipt_portion_id', $portion->id));
    $edit = [...$data, 'edit_token' => $token, 'lines' => [['receipt_portion_id' => $portion->id, 'quantity' => '2', 'unit_cost' => '2']]];
    $this->put('/purchasing/bills/'.$bill->id, $edit)->assertSessionHasNoErrors();
    expect($bill->fresh()->total)->toBe('4.00');
    expect($bill->lines()->sole()->quantity)->toBe('2.000000');
    $this->put('/purchasing/bills/'.$bill->id, $edit)->assertInvalid(['edit_token']);
    $otherOrder = confirmedOrder(purchaseOrderPayload($location, $supplier, $product));
    $otherReceipt = receivePurchase($otherOrder);
    $otherPortion = ReceiptPortion::where('document_id', $otherReceipt->id)->sole();
    $moved = [...$edit, 'purchase_order_id' => $otherOrder->id, 'edit_token' => app(PurchasingService::class)->billEditToken($bill->fresh()), 'lines' => [['receipt_portion_id' => $otherPortion->id, 'quantity' => '2', 'unit_cost' => '2']]];
    $this->put('/purchasing/bills/'.$bill->id, $moved)->assertSessionHasNoErrors();
    expect($bill->fresh()->purchase_order_id)->toBe($otherOrder->id);
    $this->post('/purchasing/bills/'.$bill->id.'/post')->assertSessionHasNoErrors();
    $this->put('/purchasing/bills/'.$bill->id, [...$edit, 'edit_token' => app(PurchasingService::class)->billEditToken($bill->fresh())])->assertInvalid(['action']);
    expect(SupplierBill::count())->toBe(1);
    expect(StockMovement::count())->toBe(2);
});
