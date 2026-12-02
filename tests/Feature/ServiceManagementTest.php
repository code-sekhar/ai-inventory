<?php

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAllocation;
use App\Models\CustomerCollection;
use App\Models\CustomerDevice;
use App\Models\CustomerRefund;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\ServiceConsumption;
use App\Models\ServiceDeposit;
use App\Models\ServiceEstimate;
use App\Models\ServiceEvent;
use App\Models\ServiceJob;
use App\Models\ServicePartReturn;
use App\Models\ServicePhoto;
use App\Models\ServiceReservation;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\PermissionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});
function repairFixture(bool $serial = false): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $owner = User::factory()->create();
    $member = Membership::factory()->for($company)->for($owner)->create();
    $branch = Branch::factory()->for($company)->create();
    $location = StockLocation::factory()->for($branch)->create(['company_id' => $company->id]);
    $member->branches()->attach($branch, ['company_id' => $company->id]);
    setPermissionsTeamId($company->id);
    $owner->assignRole(Role::where('company_id', $company->id)->where('name', 'Owner')->sole());
    setPermissionsTeamId(null);
    test()->actingAs($owner)->withSession(['company_id' => $company->id]);
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $product = Product::factory()->for($company)->create(['selling_price' => '20', 'low_stock_threshold' => '0']);
    $product->unit->update(['quantity_precision' => $serial ? 0 : 6]);
    if ($serial) {
        $product->update(['type' => 'serial']);
    }$labour = Product::factory()->for($company)->create(['type' => 'service', 'selling_price' => '50', 'low_stock_threshold' => '0']);
    $key = Str::uuid()->toString();
    test()->post('/inventory/documents', ['request_key' => $key, 'location_id' => $location->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Repair fixture opening', 'lines' => [['product_id' => $product->id, 'quantity' => $serial ? '1' : '5', 'unit_cost' => $serial ? null : '3', 'serials' => $serial ? [['number' => 'DEVICE-PART-1', 'cost' => '3.12345678']] : []]]])->assertSessionHasNoErrors();
    test()->post('/inventory/documents/'.StockDocument::where('request_key', $key)->sole()->id.'/post')->assertSessionHasNoErrors();
    test()->post('/service/jobs', ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'location_id' => $location->id, 'device_type' => 'Laptop', 'brand' => 'Customer brand', 'model' => 'Customer model', 'serial' => 'CUSTOMER-DEVICE-1', 'complaint' => 'Does not start', 'condition' => 'Used with scratches', 'accessories' => 'Charger', 'customer_supplied_parts' => 'Customer supplied case only, not stock', 'acknowledgement' => $customer->name])->assertSessionHasNoErrors();

    return [$company, $owner, $location, $product, $labour, ServiceJob::sole()];
}
function repairAction(ServiceJob $job, string $action, array $extra = [])
{
    return test()->post('/service/jobs/'.$job->id.'/'.$action, ['request_key' => Str::uuid()->toString(), 'version' => $job->fresh()->version, 'reason' => 'Verified '.$action, ...$extra]);
}
function repairApproved(ServiceJob $job, User $owner, Product $part, Product $labour, string $qty = '2'): void
{
    repairAction($job, 'assign', ['technician_id' => $owner->id])->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'Diagnosing'])->assertSessionHasNoErrors();
    repairAction($job, 'estimate', ['lines' => [['product_id' => $part->id, 'kind' => 'part', 'quantity' => $qty, 'unit_price' => '20'], ['product_id' => $labour->id, 'kind' => 'labour', 'quantity' => '1', 'unit_price' => '50']]])->assertSessionHasNoErrors();
    repairAction($job, 'approval', ['estimate_id' => $job->fresh()->estimate_id, 'approved' => true, 'channel' => 'staff_recorded_in_person', 'customer_name' => 'Verified customer'])->assertSessionHasNoErrors();
}
function repairConsume(ServiceJob $job, Product $p, string $quantity = '2', array $ids = []): ServiceConsumption
{
    repairAction($job, 'reserve', ['product_id' => $p->id, 'quantity' => $quantity, 'serial_ids' => $ids])->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'In Progress'])->assertSessionHasNoErrors();
    repairAction($job, 'consume', ['reservation_id' => ServiceReservation::where('job_id', $job->id)->latest('id')->firstOrFail()->id, 'quantity' => $quantity])->assertSessionHasNoErrors();

    return ServiceConsumption::where('job_id', $job->id)->latest('id')->firstOrFail();
}
function repairQc(ServiceJob $job): void
{
    repairAction($job, 'transition', ['status' => 'Quality Check'])->assertSessionHasNoErrors();
    repairAction($job, 'qc', ['checklist' => ['functional' => true, 'safety' => true, 'accessories' => true, 'cleanliness' => true]])->assertSessionHasNoErrors();
}

test('full repair lifecycle uses one stock issue and one deposit allocation with immutable invoice and linked rework', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    repairAction($job, 'deposit', ['amount' => '40', 'method' => 'upi', 'reference' => 'Manual deposit'])->assertSessionHasNoErrors();
    expect(CustomerCollection::sole()->earmarked_amount)->toBe('40.00');
    expect(CustomerCollection::sole()->unallocated_amount)->toBe('0.00');
    $consumed = repairConsume($job, $part);
    expect($consumed->value)->toBe('6.00000000');
    repairQc($job);
    $key = Str::uuid()->toString();
    $input = ['request_key' => $key, 'version' => $job->fresh()->version, 'reason' => 'Final approved charges'];
    $this->post('/service/jobs/'.$job->id.'/invoice', $input)->assertSessionHasNoErrors();
    $this->post('/service/jobs/'.$job->id.'/invoice', $input)->assertSessionHasNoErrors();
    $invoice = SalesInvoice::sole();
    expect($invoice->total)->toBe('90.00');
    expect($invoice->outstanding)->toBe('50.00');
    expect(InventoryBalance::sole()->quantity)->toBe('3.000000');
    expect(StockMovement::count())->toBe(2);
    expect(StockDocument::where('kind', 'sale')->count())->toBe(0);
    expect(ServiceDeposit::sole()->allocated)->toBe('40.00');
    $this->post('/sales/invoices/'.$invoice->id.'/return', ['request_key' => Str::uuid()->toString(), 'reason' => 'Unsafe generic shortcut', 'lines' => [['sale_line_id' => $invoice->lines()->first()->id, 'quantity' => '1', 'disposition' => 'restock', 'serial_ids' => []]]])->assertInvalid(['action']);
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'sale_id' => $invoice->id, 'branch_id' => $loc->branch_id, 'amount' => '50', 'allocation_amount' => '50', 'method' => 'upi', 'reference' => 'Final manual collection'])->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'Ready for Collection'])->assertSessionHasNoErrors();
    repairAction($job, 'deliver', ['accessory_checklist' => 'Charger returned', 'acknowledgement' => 'Customer collected', 'warranty_days' => 90, 'warranty_terms' => 'Labour warranty only'])->assertSessionHasNoErrors();
    expect($job->fresh()->status)->toBe('Delivered');
    repairAction($job, 'consume', ['reservation_id' => ServiceReservation::sole()->id, 'quantity' => '1'])->assertInvalid(['action']);
    repairAction($job, 'rework', ['accessories' => 'Charger', 'acknowledgement' => 'Returned for diagnosis'])->assertSessionHasNoErrors();
    expect(ServiceJob::count())->toBe(2);
    expect(ServiceJob::where('parent_id', $job->id)->sole()->status)->toBe('Received');
    expect($job->fresh()->status)->toBe('Delivered');
});

test('active reservations block POS negative adjustments and receipt reversal without changing physical stock', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour, '5');
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '5'])->assertSessionHasNoErrors();
    expect(InventoryBalance::sole()->quantity)->toBe('5.000000');
    $this->getJson('/pos/search/products?location_id='.$loc->id.'&search='.$part->sku)->assertJsonPath('0.available', '0.000000')->assertJsonPath('0.reserved', '5.000000');
    $this->post('/pos/checkout', ['request_key' => Str::uuid()->toString(), 'location_id' => $loc->id, 'lines' => [['product_id' => $part->id, 'quantity' => '1', 'unit_price' => '20', 'serial_ids' => []]], 'payments' => [['method' => 'upi', 'amount' => '20']]])->assertInvalid(['lines']);
    $opening = StockDocument::where('kind', 'opening')->sole();
    $this->post('/inventory/documents/'.$opening->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'reason' => 'Cannot remove reserved receipt'])->assertInvalid(['lines']);
    expect(InventoryBalance::sole()->quantity)->toBe('5.000000');
    expect(SalesInvoice::count())->toBe(0);
    repairAction($job, 'release', ['reservation_id' => ServiceReservation::sole()->id])->assertSessionHasNoErrors();
    $this->post('/inventory/documents/'.$opening->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'reason' => 'Reservation released'])->assertSessionHasNoErrors();
    expect(InventoryBalance::sole()->quantity)->toBe('0.000000');
});

test('unused consumption returns exact original value and installed parts cannot restock', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    $consumed = repairConsume($job, $part);
    repairAction($job, 'part-return', ['consumption_id' => $consumed->id, 'quantity' => '0.5', 'serial_ids' => []])->assertSessionHasNoErrors();
    expect(ServicePartReturn::sole()->value)->toBe('1.50000000');
    expect(InventoryBalance::sole()->quantity)->toBe('3.500000');
    expect(InventoryBalance::sole()->value)->toBe('10.50000000');
    repairAction($job, 'install', ['consumption_id' => $consumed->id])->assertSessionHasNoErrors();
    repairAction($job, 'part-return', ['consumption_id' => $consumed->id, 'quantity' => '0.5'])->assertInvalid(['action']);
    repairAction($job, 'cancel')->assertInvalid(['action']);
});

test('serial reservations are exclusive and return validates original consumption identity', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture(true);
    repairApproved($job, $owner, $part, $labour, '1');
    $serial = ProductSerial::sole();
    $consumed = repairConsume($job, $part, '1', [$serial->id]);
    expect($serial->fresh()->state)->toBe('service_used');
    expect($consumed->value)->toBe('3.12345678');
    repairAction($job, 'part-return', ['consumption_id' => $consumed->id, 'quantity' => '1', 'serial_ids' => [$serial->id]])->assertSessionHasNoErrors();
    expect($serial->fresh()->state)->toBe('in_stock');
    expect(InventoryBalance::sole()->value)->toBe('3.12345678');
    repairAction($job, 'part-return', ['consumption_id' => $consumed->id, 'quantity' => '1', 'serial_ids' => [$serial->id]])->assertInvalid(['quantity']);
});

function repairTechnician(Company $c, StockLocation $loc): User
{
    $user = User::factory()->create();
    $m = Membership::factory()->for($c)->for($user)->create();
    $m->branches()->attach($loc->branch_id, ['company_id' => $c->id]);
    setPermissionsTeamId($c->id);
    $user->assignRole(Role::where('company_id', $c->id)->where('name', 'Technician')->sole());
    setPermissionsTeamId(null);

    return $user;
}
function repairIntakeData(ServiceJob $job, array $extra = []): array
{
    return ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'location_id' => $job->location_id, 'device_id' => $job->device_id, 'complaint' => 'Another repair', 'condition' => 'Used', 'accessories' => 'None', 'acknowledgement' => 'Customer', ...$extra];
}

test('technicians see only assigned jobs with technical fields and no money or cost payloads', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    $tech = repairTechnician($c, $loc);
    repairAction($job, 'assign', ['technician_id' => $tech->id])->assertSessionHasNoErrors();
    $this->post('/service/jobs', repairIntakeData($job))->assertSessionHasNoErrors();
    $other = ServiceJob::where('id', '!=', $job->id)->sole();
    $this->actingAs($tech)->get('/service/jobs')->assertInertia(fn ($p) => $p->where('records.total', 1));
    $this->get('/service/jobs/'.$other->id)->assertForbidden();
    $this->get('/service/jobs/'.$job->id)->assertOk()->assertInertia(fn ($p) => $p->missing('estimates.data.0.total')->missing('estimates.data.0.lines.0.unit_price')->missing('estimates.data.0.lines.0.amount')->where('deposits', null)->where('invoice', null)->where('job.delivery', null));
    repairAction($job, 'deposit', ['amount' => '1', 'method' => 'upi', 'reference' => 'Unauthorized'])->assertForbidden();
    repairAction($job, 'estimate', ['lines' => [['product_id' => $labour->id, 'kind' => 'labour', 'quantity' => '1', 'unit_price' => '1']]])->assertForbidden();
    $this->get('/service/reports')->assertForbidden();
    repairAction($job, 'diagnosis', ['reason' => 'Assigned technical diagnosis', 'visibility' => 'internal'])->assertSessionHasNoErrors();
});

test('unauthenticated platform-only cross-company and forged device access is denied', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    auth()->logout();
    $this->get('/service/jobs')->assertRedirect('/login');
    $this->actingAs($owner);
    $foreign = Customer::factory()->create();
    $this->post('/service/jobs', repairIntakeData($job, ['customer_id' => $foreign->id]))->assertInvalid(['customer_id']);
    $otherCustomer = Customer::factory()->create(['company_id' => $c->id]);
    $device = CustomerDevice::factory()->create(['customer_id' => $otherCustomer->id, 'company_id' => $c->id]);
    $this->post('/service/jobs', repairIntakeData($job, ['device_id' => $device->id]))->assertInvalid(['device_id']);
    $this->post('/service/jobs', repairIntakeData($job, ['pin' => '1234']))->assertInvalid(['pin']);
    expect(ServiceJob::count())->toBe(1);
    $owner->forceFill(['is_platform_admin' => true])->save();
    setPermissionsTeamId($c->id);
    $owner->syncRoles([]);
    setPermissionsTeamId(null);
    $this->get('/service/jobs/'.$job->id)->assertForbidden();
});

test('job mutation versions and idempotency keys prevent stale edits and duplicate history', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    $input = ['request_key' => Str::uuid()->toString(), 'version' => 1, 'reason' => 'Customer-visible update', 'visibility' => 'customer'];
    $this->post('/service/jobs/'.$job->id.'/note', $input)->assertSessionHasNoErrors();
    $this->post('/service/jobs/'.$job->id.'/note', $input)->assertSessionHasNoErrors();
    expect($job->fresh()->version)->toBe(2);
    expect(ServiceEvent::where('job_id', $job->id)->where('action', 'note')->count())->toBe(1);
    $this->post('/service/jobs/'.$job->id.'/note', [...$input, 'reason' => 'Changed same key'])->assertInvalid(['request_key']);
    $this->post('/service/jobs/'.$job->id.'/note', [...$input, 'request_key' => Str::uuid()->toString()])->assertInvalid(['version']);
});

test('new estimate versions invalidate approval and approved versions cannot be edited', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    $approved = ServiceEstimate::sole();
    expect(fn () => $approved->update(['total' => '1']))->toThrow(LogicException::class);
    repairAction($job, 'estimate', ['lines' => [['product_id' => $part->id, 'kind' => 'part', 'quantity' => '2', 'unit_price' => '21']]])->assertSessionHasNoErrors();
    expect(ServiceEstimate::count())->toBe(2);
    expect($approved->fresh()->total)->toBe('90.00');
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '1'])->assertInvalid(['action']);
    repairAction($job, 'approval', ['estimate_id' => $job->fresh()->estimate_id, 'approved' => false, 'channel' => 'staff_recorded_phone', 'customer_name' => 'Customer'])->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'In Progress'])->assertInvalid(['action']);
});

test('negative adjustments and positive receipt reversals cannot take reserved on-hand', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    $key = Str::uuid()->toString();
    $this->post('/inventory/documents', ['request_key' => $key, 'location_id' => $loc->id, 'kind' => 'positive', 'effective_date' => now()->toDateString(), 'reason' => 'Positive fixture receipt', 'lines' => [['product_id' => $part->id, 'quantity' => '2', 'unit_cost' => '10', 'serials' => []]]])->assertSessionHasNoErrors();
    $positive = StockDocument::where('request_key', $key)->sole();
    $this->post('/inventory/documents/'.$positive->id.'/post')->assertSessionHasNoErrors();
    repairApproved($job, $owner, $part, $labour, '7');
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '7'])->assertSessionHasNoErrors();
    $this->post('/inventory/documents/'.$positive->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'reason' => 'Cannot remove reserved receipts'])->assertInvalid(['lines']);
    $negativeKey = Str::uuid()->toString();
    $this->post('/inventory/documents', ['request_key' => $negativeKey, 'location_id' => $loc->id, 'kind' => 'negative', 'effective_date' => now()->toDateString(), 'reason' => 'Cannot issue reserved stock', 'lines' => [['product_id' => $part->id, 'quantity' => '1', 'unit_cost' => null, 'serials' => []]]])->assertSessionHasNoErrors();
    $negative = StockDocument::where('request_key', $negativeKey)->sole();
    $this->post('/inventory/documents/'.$negative->id.'/post')->assertInvalid(['lines']);
    expect(InventoryBalance::sole()->quantity)->toBe('7.000000');
});

test('reserved serials disappear from POS selection and cannot be sold or reserved twice', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture(true);
    repairApproved($job, $owner, $part, $labour, '1');
    $serial = ProductSerial::sole();
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '1', 'serial_ids' => [$serial->id]])->assertSessionHasNoErrors();
    $this->getJson('/pos/products/'.$part->id.'/serials?location_id='.$loc->id)->assertJsonPath('total', 0);
    $this->postJson('/pos/quote', ['location_id' => $loc->id, 'lines' => [['product_id' => $part->id, 'quantity' => '1', 'unit_price' => '20', 'serial_ids' => [$serial->id]]]])->assertUnprocessable();
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '1', 'serial_ids' => [$serial->id]])->assertInvalid(['quantity']);
    expect(ProductSerial::sole()->state)->toBe('in_stock');
});

test('cancellation releases reservations and deposit credit but does not pretend to refund cash', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '2'])->assertSessionHasNoErrors();
    repairAction($job, 'deposit', ['amount' => '50', 'method' => 'upi', 'reference' => 'Cancellation deposit'])->assertSessionHasNoErrors();
    $collection = CustomerCollection::sole();
    $this->post('/sales/collections/'.$collection->id.'/reverse', ['reason' => 'Cannot spend earmark'])->assertInvalid(['action']);
    $this->post('/sales/refunds', ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'amount' => '1', 'method' => 'upi', 'reference' => 'Premature', 'reason' => 'Must release first'])->assertInvalid(['amount']);
    repairAction($job, 'cancel')->assertSessionHasNoErrors();
    expect($job->fresh()->status)->toBe('Cancelled');
    expect(ServiceReservation::sole()->state)->toBe('released');
    expect($collection->fresh()->unallocated_amount)->toBe('50.00');
    expect($collection->fresh()->earmarked_amount)->toBe('0.00');
    expect(CustomerRefund::count())->toBe(0);
    $this->post('/sales/refunds', ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'amount' => '50', 'method' => 'upi', 'reference' => 'Manual refund after cancellation', 'reason' => 'Released job credit'])->assertSessionHasNoErrors();
    expect(CustomerRefund::sole()->amount)->toBe('50.00');
});

test('one customer advance cannot be earmarked to two jobs or spent through ordinary allocation', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    $this->post('/service/jobs', repairIntakeData($job))->assertSessionHasNoErrors();
    $other = ServiceJob::where('id', '!=', $job->id)->sole();
    $key = Str::uuid()->toString();
    $this->post('/sales/collections', ['request_key' => $key, 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'amount' => '50', 'method' => 'upi', 'reference' => 'Independent advance'])->assertSessionHasNoErrors();
    $collection = CustomerCollection::where('request_key', $key)->sole();
    repairAction($job, 'deposit', ['collection_id' => $collection->id, 'amount' => '30'])->assertSessionHasNoErrors();
    repairAction($other, 'deposit', ['collection_id' => $collection->id, 'amount' => '30'])->assertInvalid(['amount']);
    expect(ServiceDeposit::count())->toBe(1);
    expect($collection->fresh()->earmarked_amount)->toBe('30.00');
    expect($collection->fresh()->unallocated_amount)->toBe('20.00');
    $saleKey = Str::uuid()->toString();
    $this->post('/pos/checkout', ['request_key' => $saleKey, 'location_id' => $loc->id, 'customer_id' => $job->customer_id, 'lines' => [['product_id' => $labour->id, 'quantity' => '1', 'unit_price' => '50', 'serial_ids' => []]], 'payments' => []])->assertSessionHasNoErrors();
    $sale = SalesInvoice::where('request_key', $saleKey)->sole();
    $this->post('/sales/collections/'.$collection->id.'/allocate', ['request_key' => Str::uuid()->toString(), 'sale_id' => $sale->id, 'amount' => '30'])->assertInvalid(['amount']);
});

test('failed stock posting atomically restores the reservation and consumption history', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    repairAction($job, 'reserve', ['product_id' => $part->id, 'quantity' => '2'])->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'In Progress'])->assertSessionHasNoErrors();
    $version = $job->fresh()->version;
    $loc->update(['is_active' => false]);
    repairAction($job, 'consume', ['reservation_id' => ServiceReservation::sole()->id, 'quantity' => '2'])->assertInvalid(['location_id']);
    expect(ServiceConsumption::count())->toBe(0);
    expect(ServiceReservation::sole()->remaining)->toBe('2.000000');
    expect($job->fresh()->version)->toBe($version);
    expect(StockMovement::count())->toBe(1);
    expect(InventoryBalance::sole()->quantity)->toBe('5.000000');
});

test('passing QC and a posted invoice are delivery prerequisites and later technical work invalidates QC', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    $consumed = repairConsume($job, $part);
    repairQc($job);
    repairAction($job, 'install', ['consumption_id' => $consumed->id])->assertSessionHasNoErrors();
    repairAction($job, 'invoice')->assertInvalid(['action']);
    repairAction($job, 'qc', ['checklist' => ['functional' => true, 'safety' => true, 'accessories' => true, 'cleanliness' => true]])->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'Ready for Collection'])->assertSessionHasNoErrors();
    repairAction($job, 'deliver', ['accessory_checklist' => 'All returned', 'acknowledgement' => 'Customer', 'warranty_days' => 30])->assertInvalid(['action']);
    repairAction($job, 'invoice')->assertSessionHasNoErrors();
    repairAction($job, 'deliver', ['accessory_checklist' => 'All returned', 'acknowledgement' => 'Customer', 'warranty_days' => 30])->assertInvalid(['credit_reason']);
    expect($job->fresh()->status)->toBe('Ready for Collection');
});

test('service deposit allocations cannot be generically reversed and final invoicing is immutable', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    repairAction($job, 'deposit', ['amount' => '100', 'method' => 'upi', 'reference' => 'More than final invoice'])->assertSessionHasNoErrors();
    repairConsume($job, $part);
    repairQc($job);
    repairAction($job, 'invoice')->assertSessionHasNoErrors();
    expect(ServiceDeposit::sole()->remaining)->toBe('10.00');
    expect(CustomerCollection::sole()->earmarked_amount)->toBe('10.00');
    $allocation = CustomerAllocation::sole();
    $this->post('/sales/allocations/'.$allocation->id.'/reverse', ['request_key' => Str::uuid()->toString(), 'amount' => '1', 'reason' => 'Unsafe generic reversal'])->assertInvalid(['action']);
    repairAction($job, 'invoice')->assertInvalid(['action']);
    repairAction($job, 'cancel')->assertInvalid(['action']);
    expect(SalesInvoice::count())->toBe(1);
    expect(StockMovement::count())->toBe(2);
    repairAction($job, 'deposit-release', ['deposit_id' => ServiceDeposit::sole()->id])->assertSessionHasNoErrors();
    expect(CustomerCollection::sole()->unallocated_amount)->toBe('10.00');
});

test('private intake images validate type and enforce assigned-job downloads', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    Storage::fake('local');
    $file = UploadedFile::fake()->image('intake.jpg', 32, 32);
    repairAction($job, 'photos', ['photos' => [$file]])->assertSessionHasNoErrors();
    $photo = ServicePhoto::sole();
    Storage::disk('local')->assertExists($photo->path);
    $this->get('/service/photos/'.$photo->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    repairAction($job, 'photos', ['photos' => [UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml')]])->assertInvalid(['photos.0']);
    $tech = repairTechnician($c, $loc);
    $this->actingAs($tech)->get('/service/photos/'.$photo->id)->assertForbidden();
    expect(ServicePhoto::count())->toBe(1);
});

test('service managers cannot deliver unpaid work without explicit credit-delivery authority', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    repairConsume($job, $part);
    repairQc($job);
    repairAction($job, 'invoice')->assertSessionHasNoErrors();
    repairAction($job, 'transition', ['status' => 'Ready for Collection'])->assertSessionHasNoErrors();
    setPermissionsTeamId($c->id);
    $owner->syncRoles([Role::where('company_id', $c->id)->where('name', 'Service Manager')->sole()]);
    $owner->unsetRelation('roles')->unsetRelation('permissions');
    setPermissionsTeamId(null);
    $data = ['accessory_checklist' => 'Charger returned', 'acknowledgement' => 'Customer', 'warranty_days' => 30, 'credit_reason' => 'Not enough authority'];
    repairAction($job, 'deliver', $data)->assertForbidden();
    $invoice = SalesInvoice::sole();
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'sale_id' => $invoice->id, 'branch_id' => $loc->branch_id, 'amount' => '90', 'allocation_amount' => '90', 'method' => 'upi', 'reference' => 'Settlement'])->assertSessionHasNoErrors();
    repairAction($job, 'deliver', [...$data, 'credit_reason' => ''])->assertSessionHasNoErrors();
    expect($job->fresh()->status)->toBe('Delivered');
});

test('service reports and financial summaries stay within the selected branch', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    $branch = Branch::factory()->for($c)->create();
    $otherLoc = StockLocation::factory()->for($branch)->create(['company_id' => $c->id]);
    $this->post('/service/jobs', repairIntakeData($job, ['location_id' => $otherLoc->id]))->assertSessionHasNoErrors();
    $other = ServiceJob::where('id', '!=', $job->id)->sole();
    repairAction($other, 'deposit', ['amount' => '100', 'method' => 'upi', 'reference' => 'Other branch deposit'])->assertSessionHasNoErrors();
    $this->withSession(['company_id' => $c->id, 'branch_id' => $loc->branch_id]);
    $this->get('/service/reports')->assertOk()->assertInertia(fn ($p) => $p->where('records.total', 1)->where('finance.active_earmarks', '0.00')->where('finance.approved_estimate_charges', '90.00'));
    $tech = repairTechnician($c, $loc);
    $this->actingAs($tech)->get('/service/jobs/'.$other->id)->assertForbidden();
});

test('cash service deposits and later refunds use the existing authorized register without counting change as credit', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    $register = CashRegister::factory()->create(['company_id' => $c->id, 'branch_id' => $loc->branch_id]);
    $key = Str::uuid()->toString();
    $this->post('/sales/sessions', ['request_key' => $key, 'register_id' => $register->id, 'opening_float' => '100'])->assertSessionHasNoErrors();
    $session = RegisterSession::where('request_key', $key)->sole();
    repairAction($job, 'deposit', ['amount' => '40', 'method' => 'cash', 'tendered' => '50', 'reference' => 'Cash deposit'])->assertInvalid(['session_id']);
    repairAction($job, 'deposit', ['amount' => '40', 'method' => 'cash', 'tendered' => '50', 'session_id' => $session->id, 'reference' => 'Cash deposit'])->assertSessionHasNoErrors();
    expect($session->fresh()->expected_cash)->toBe('140.00');
    expect(CustomerCollection::sole()->change_amount)->toBe('10.00');
    repairAction($job, 'cancel')->assertSessionHasNoErrors();
    $this->post('/sales/refunds', ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $loc->branch_id, 'session_id' => $session->id, 'amount' => '40', 'method' => 'cash', 'reference' => 'Manual cancelled-job refund', 'reason' => 'Released deposit returned'])->assertSessionHasNoErrors();
    expect($session->fresh()->expected_cash)->toBe('100.00');
    expect(CustomerCollection::sole()->refunded_amount)->toBe('40.00');
});

test('assignment changes retain before and after technician identity and job cards preserve intake snapshots', function () {
    [$c,$owner,$loc,$part,$labour,$job] = repairFixture();
    $tech = repairTechnician($c, $loc);
    repairAction($job, 'assign', ['technician_id' => $owner->id])->assertSessionHasNoErrors();
    repairAction($job, 'assign', ['technician_id' => $tech->id])->assertSessionHasNoErrors();
    $event = ServiceEvent::where('job_id', $job->id)->where('action', 'assign')->latest('id')->firstOrFail();
    expect($event->data['before']['technician_name'])->toBe($owner->name);
    expect($event->data['after']['technician_name'])->toBe($tech->name);
    $customer = Customer::findOrFail($job->customer_id);
    $old = $customer->name;
    $customer->update(['name' => 'Changed customer profile']);
    $this->get('/service/jobs/'.$job->id.'/card')->assertOk()->assertInertia(fn ($p) => $p->where('snapshot.customer.name', $old)->where('snapshot.device.serial', 'CUSTOMER-DEVICE-1'));
});

test('existing advance selector accepts its hidden blank reference without recording money twice', function () {
    [$company, $owner, $location, $part, $labour, $job] = repairFixture();
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'customer_id' => $job->customer_id, 'branch_id' => $location->branch_id, 'amount' => '20', 'method' => 'upi', 'reference' => 'Previously recorded advance'])->assertSessionHasNoErrors();
    $collection = CustomerCollection::sole();

    repairAction($job, 'deposit', ['collection_id' => $collection->id, 'amount' => '20', 'method' => 'upi', 'reference' => ''])->assertSessionHasNoErrors();

    expect(CustomerCollection::count())->toBe(1);
    expect($collection->fresh()->earmarked_amount)->toBe('20.00');
    expect($collection->fresh()->unallocated_amount)->toBe('0.00');
    expect(ServiceDeposit::sole()->remaining)->toBe('20.00');
});

test('cancelled estimates leave active charge totals and rework children remain assignment scoped', function () {
    [$company, $owner, $location, $part, $labour, $job] = repairFixture();
    repairApproved($job, $owner, $part, $labour);
    repairAction($job, 'cancel')->assertSessionHasNoErrors();
    $this->get('/service/reports')->assertOk()->assertInertia(fn ($page) => $page->where('finance.approved_estimate_charges', '0.00'));
    repairAction($job, 'rework', ['accessories' => 'Cable', 'acknowledgement' => 'Customer'])->assertSessionHasNoErrors();
    $child = ServiceJob::where('parent_id', $job->id)->sole();
    $this->get('/service/jobs/'.$job->id)->assertOk()->assertInertia(fn ($page) => $page->where('reworks.total', 1)->where('reworks.data.0.id', $child->id));
    $tech = repairTechnician($company, $location);
    $job->update(['technician_id' => $tech->id, 'technician_name' => $tech->name]);

    $this->actingAs($tech)->get('/service/jobs/'.$job->id)->assertOk()->assertInertia(fn ($page) => $page->where('reworks.total', 0));
    $this->get('/service/jobs/'.$child->id)->assertForbidden();
});
