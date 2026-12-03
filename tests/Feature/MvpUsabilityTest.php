<?php

use App\FoundationService;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\Membership;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\ServiceJob;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

function mvpWorkspace(): array
{
    $owner = User::factory()->create();
    $company = app(FoundationService::class)->createCompany($owner, ['name' => 'Pilot workshop', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
    test()->actingAs($owner)->withSession(['company_id' => $company->id]);

    return [$owner, $company, StockLocation::where('company_id', $company->id)->sole()];
}

test('setup reads facts without creating transactions and cash remains optional for service-only shops', function () {
    [$owner, $company, $location] = mvpWorkspace();
    $this->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('overview.setup.2.done', false)->where('overview.setup.3.optional', true)->where('overview.setup.3.done', false));
    Product::factory()->for($company)->create(['type' => 'service']);
    $this->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('overview.setup.2.done', true)->has('overview.setup', 5)->where('overview.setup.4.done', false));
    expect(SalesInvoice::count())->toBe(0);
    expect(StockDocument::count())->toBe(0);
    expect(CustomerCollection::count())->toBe(0);
});

test('setup recognizes stock history and a first sale only after real successful workflows', function () {
    [$owner, $company, $location] = mvpWorkspace();
    $product = Product::factory()->for($company)->create(['selling_price' => '10']);
    $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.setup.3.done', false));
    $key = Str::uuid()->toString();
    $this->post('/inventory/documents', ['request_key' => $key, 'location_id' => $location->id, 'kind' => 'opening', 'effective_date' => now()->toDateString(), 'reason' => 'Initial shop stock', 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => '3', 'serials' => []]]])->assertSessionHasNoErrors();
    $doc = StockDocument::where('request_key', $key)->sole();
    $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.setup.3.done', false));
    $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasNoErrors();
    $this->post('/pos/checkout', ['request_key' => Str::uuid()->toString(), 'location_id' => $location->id, 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '10', 'serial_ids' => []]], 'payments' => [['method' => 'upi', 'amount' => '10']]])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.setup.3.done', true)->where('overview.setup.5.done', true));
});

test('overview sums exact strings in company-local day and selected branch without leaking another company', function () {
    [$owner, $company, $location] = mvpWorkspace();
    $this->travelTo(Carbon::parse('2026-12-01 18:00:00 UTC'));
    $service = Product::factory()->for($company)->create(['type' => 'service', 'selling_price' => '0.10']);
    foreach (['2026-12-01 18:00:00 UTC', '2026-12-01 20:00:00 UTC'] as $time) {
        $this->travelTo(Carbon::parse($time));
        $this->post('/pos/checkout', ['request_key' => Str::uuid()->toString(), 'location_id' => $location->id, 'lines' => [['product_id' => $service->id, 'quantity' => '3', 'unit_price' => '0.10', 'serial_ids' => []]], 'payments' => [['method' => 'upi', 'amount' => '0.30']]])->assertSessionHasNoErrors();
    }
    $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.today', '2026-12-02')->where('overview.metrics.0.value', '0.30')->where('overview.metrics.1.value', '0.30')->where('overview.currency', 'INR'));
    $otherOwner = User::factory()->create();
    $otherCompany = app(FoundationService::class)->createCompany($otherOwner, ['name' => 'Other company', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
    $otherLocation = StockLocation::where('company_id', $otherCompany->id)->sole();
    $otherService = Product::factory()->for($otherCompany)->create(['type' => 'service', 'selling_price' => '900']);
    $this->actingAs($otherOwner)->withSession(['company_id' => $otherCompany->id])->post('/pos/checkout', ['request_key' => Str::uuid()->toString(), 'location_id' => $otherLocation->id, 'lines' => [['product_id' => $otherService->id, 'quantity' => '1', 'unit_price' => '900', 'serial_ids' => []]], 'payments' => [['method' => 'upi', 'amount' => '900']]])->assertSessionHasNoErrors();
    $this->actingAs($owner)->withSession(['company_id' => $company->id])->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.metrics.0.value', '0.30')->where('overview.metrics.1.value', '0.30'));
    $branch = Branch::factory()->for($company)->create();
    $this->withSession(['company_id' => $company->id, 'branch_id' => $branch->id])->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.metrics.0.value', '0.00')->where('overview.metrics.1.value', '0.00'));
});

test('cashiers and technicians receive no owner financial totals or setup authority', function () {
    [$owner, $company, $location] = mvpWorkspace();
    foreach (['Cashier', 'Technician'] as $role) {
        $staff = User::factory()->create();
        $membership = Membership::factory()->for($company)->for($staff)->create();
        $membership->branches()->attach($location->branch_id, ['company_id' => $company->id]);
        setPermissionsTeamId($company->id);
        $staff->assignRole(Role::where('company_id', $company->id)->where('name', $role)->sole());
        setPermissionsTeamId(null);
        $this->actingAs($staff)->withSession(['company_id' => $company->id])->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('overview.setup', [])->where('overview.metrics', fn ($rows) => collect($rows)->every(fn ($row) => ! in_array($row['label'], ['Sales invoiced today', 'Collections recorded today', 'Gross customer dues']))));
    }
});

test('destinations distinguish platform-only users single memberships and multiple companies', function () {
    $platform = User::factory()->create();
    $platform->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($platform)->get('/dashboard')->assertRedirect('/platform');
    [$owner, $company] = mvpWorkspace();
    $this->withSession(['company_id' => null])->get('/dashboard')->assertRedirect('/dashboard')->assertSessionHas('company_id', $company->id);
    app(FoundationService::class)->createCompany($owner, ['name' => 'Second workshop', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
    $this->withSession(['company_id' => null])->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('overview', null)->has('workspace.companies', 2));
});

test('getting started requires authentication and is available without company creation', function () {
    $this->get('/getting-started')->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/getting-started')->assertOk()->assertInertia(fn ($p) => $p->component('getting-started'));
});

test('a labour-only repair can be approved invoiced collected and delivered without stock or a cash register', function () {
    [$owner, $company, $location] = mvpWorkspace();
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $labour = Product::factory()->for($company)->create(['type' => 'service', 'selling_price' => '50']);
    $this->post('/service/jobs', ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'location_id' => $location->id, 'device_type' => 'Laptop', 'brand' => 'Customer brand', 'model' => 'Customer model', 'complaint' => 'Software diagnosis', 'condition' => 'Intact', 'accessories' => 'Charger', 'acknowledgement' => $customer->name])->assertSessionHasNoErrors();
    $job = ServiceJob::sole();
    $action = function (string $action, array $data = []) use ($job) {
        return $this->post('/service/jobs/'.$job->id.'/'.$action, ['request_key' => Str::uuid()->toString(), 'version' => $job->fresh()->version, 'reason' => 'Owner pilot '.$action, ...$data]);
    };
    $action('assign', ['technician_id' => $owner->id])->assertSessionHasNoErrors();
    $action('transition', ['status' => 'Diagnosing'])->assertSessionHasNoErrors();
    $action('estimate', ['lines' => [['product_id' => $labour->id, 'kind' => 'labour', 'quantity' => '1', 'unit_price' => '50']]])->assertSessionHasNoErrors();
    $action('approval', ['estimate_id' => $job->fresh()->estimate_id, 'approved' => true, 'channel' => 'staff_recorded_in_person', 'customer_name' => $customer->name])->assertSessionHasNoErrors();
    expect($job->fresh()->status)->toBe('In Progress');
    $action('transition', ['status' => 'Quality Check'])->assertSessionHasNoErrors();
    $action('qc', ['checklist' => ['functional' => true, 'safety' => true, 'accessories' => true, 'cleanliness' => true]])->assertSessionHasNoErrors();
    $action('invoice')->assertSessionHasNoErrors();
    $invoice = SalesInvoice::sole();
    $this->post('/sales/collections', ['request_key' => Str::uuid()->toString(), 'branch_id' => $location->branch_id, 'customer_id' => $customer->id, 'sale_id' => $invoice->id, 'amount' => '50', 'allocation_amount' => '50', 'method' => 'upi', 'reference' => 'Manually recorded repair payment'])->assertSessionHasNoErrors();
    $action('transition', ['status' => 'Ready for Collection'])->assertSessionHasNoErrors();
    $action('deliver', ['accessory_checklist' => 'Charger returned', 'acknowledgement' => $customer->name, 'warranty_days' => 0])->assertSessionHasNoErrors();
    expect($job->fresh()->status)->toBe('Delivered');
    expect(StockMovement::count())->toBe(0);
    expect(RegisterSession::count())->toBe(0);
    $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.setup.4.done', true));
});

test('technician dashboard workload counts only assigned jobs even within the same branch', function () {
    [$owner, $company, $location] = mvpWorkspace();
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $tech = User::factory()->create();
    $member = Membership::factory()->for($company)->for($tech)->create();
    $member->branches()->attach($location->branch_id, ['company_id' => $company->id]);
    setPermissionsTeamId($company->id);
    $tech->assignRole(Role::where('company_id', $company->id)->where('name', 'Technician')->sole());
    setPermissionsTeamId(null);
    for ($index = 0; $index < 2; $index++) {
        $this->post('/service/jobs', ['request_key' => Str::uuid()->toString(), 'customer_id' => $customer->id, 'location_id' => $location->id, 'device_type' => 'Laptop', 'brand' => 'Customer brand', 'model' => 'Model '.$index, 'complaint' => 'Diagnosis', 'condition' => 'Intact', 'accessories' => 'None', 'acknowledgement' => $customer->name])->assertSessionHasNoErrors();
    }
    $job = ServiceJob::firstOrFail();
    $this->post('/service/jobs/'.$job->id.'/assign', ['request_key' => Str::uuid()->toString(), 'version' => $job->version, 'reason' => 'Assigned technical work', 'technician_id' => $tech->id])->assertSessionHasNoErrors();

    $this->actingAs($tech)->get('/dashboard')->assertInertia(fn ($p) => $p->where('overview.metrics.0.label', 'My open repairs')->where('overview.metrics.0.value', 1)->has('overview.metrics', 3)->where('overview.setup', []));
});

test('platform-only operators can explicitly open company onboarding without gaining tenant access', function () {
    $operator = User::factory()->create();
    $operator->forceFill(['is_platform_admin' => true])->save();
    $otherCompany = Company::factory()->create();
    $this->actingAs($operator)->get('/dashboard')->assertRedirect('/platform');

    $this->get('/dashboard?workspace=start')->assertOk()->assertInertia(fn ($page) => $page
        ->component('dashboard')->where('overview', null)->where('workspace.company', null)
        ->has('workspace.companies', 0)->where('auth.can_access_platform', true));

    $this->get('/products?workspace=start&company_id='.$otherCompany->id)->assertForbidden();
    expect(Membership::where('user_id', $operator->id)->count())->toBe(0);
    expect(Company::count())->toBe(1);
    $this->get('/dashboard')->assertRedirect('/platform');
});
