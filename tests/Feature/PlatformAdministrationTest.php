<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Membership;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\PermissionCatalog;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});

function platformCompanyOwner(): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $owner = User::factory()->create();
    $membership = Membership::factory()->for($company)->for($owner, 'user')->create();
    setPermissionsTeamId($company->id);
    $owner->assignRole(Role::where('company_id', $company->id)->where('name', 'Owner')->sole());
    setPermissionsTeamId(null);

    return [$company, $owner, $membership];
}

test('platform routes redirect guests to normal login', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/platform', '/platform/companies', '/platform/companies/1', '/platform/users', '/platform/audit']);

test('company Owners cannot access any platform route', function (string $path) {
    [$company, $owner] = platformCompanyOwner();
    $this->actingAs($owner)->withSession(['company_id' => $company->id])->get($path)->assertForbidden();
})->with(['/platform', '/platform/companies', '/platform/companies/1', '/platform/users', '/platform/audit']);

test('ordinary accounts cannot access the platform console', function () {
    $this->actingAs(User::factory()->create())->get('/platform')->assertForbidden();
});

test('platform administrators can view the console without a company membership', function (string $path, string $component) {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $page) => $page->component($component)->where('auth.can_access_platform', true)->where('workspace.company', null));
})->with([['/platform', 'platform/dashboard'], ['/platform/companies', 'platform/index'], ['/platform/users', 'platform/index'], ['/platform/audit', 'platform/index']]);

test('platform dashboard counts actual installation records', function () {
    $admin = User::factory()->platformAdmin()->create();
    $company = Company::factory()->create();
    Branch::factory()->for($company)->count(2)->create();
    Membership::factory()->for($company)->create();
    $this->actingAs($admin)->get('/platform')->assertInertia(fn (Assert $page) => $page->where('stats.companies', 1)->where('stats.users', 2)->where('stats.branches', 2)->where('stats.memberships', 1)->where('stats.locations', 0)->where('stats.platformAdmins', 1));
});

test('platform companies are searchable paginated and expose foundation metadata only', function () {
    $admin = User::factory()->platformAdmin()->create();
    Company::factory()->count(16)->create();
    $company = Company::factory()->create(['name' => 'Special Electronics']);
    $this->actingAs($admin)->get('/platform/companies')->assertInertia(fn (Assert $page) => $page->where('records.total', 17)->has('records.data', 15));
    $this->get('/platform/companies?search=SPECIAL')->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $company->id)->where('records.data.0.foundation_status', 'Setup incomplete')->missing('records.data.0.address')->missing('records.data.0.email'));
    $this->get('/platform/companies?search=nomatch')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
});

test('company foundation details do not grant membership or expose private business data', function () {
    $admin = User::factory()->platformAdmin()->create();
    $company = Company::factory()->create(['address' => 'Private address']);
    Branch::factory()->for($company)->create(['phone' => 'Private phone']);
    Membership::factory()->for($company)->create();
    $this->actingAs($admin)->get('/platform/companies/'.$company->id)->assertInertia(fn (Assert $page) => $page->component('platform/company')->where('company.foundation_status', 'Foundation ready')->where('company.memberships_count', 1)->where('company.branches_count', 1)->has('branches.data', 1)->missing('company.address')->missing('branches.data.0.phone'));
    $this->withSession(['company_id' => $company->id])->get('/workspace/company')->assertForbidden();
    $this->post('/context', ['company_id' => $company->id])->assertInvalid(['company_id']);
    expect($admin->companies()->count())->toBe(0);
    $this->get('/platform/companies/999999')->assertNotFound();
});

test('users search returns only minimal account information and no secrets', function () {
    $admin = User::factory()->platformAdmin()->create();
    $target = User::factory()->unverified()->create(['email' => 'findme@example.com']);
    $this->actingAs($admin)->get('/platform/users?search=FINDME')->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $target->id)->where('records.data.0.email_verified', false)->where('records.data.0.platform_admin', false)->missing('records.data.0.password')->missing('records.data.0.remember_token')->missing('records.data.0.roles'));
});

test('platform audit lists only platform changes and supports search', function () {
    $admin = User::factory()->platformAdmin()->create();
    AuditLog::factory()->create(['subject' => 'Private company audit']);
    PlatformAuditLog::factory()->create(['target_email' => 'operator@example.com', 'operator' => 'Setup operator']);
    $this->actingAs($admin)->get('/platform/audit?search=SETUP')->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.operator', 'Setup operator'));
    $this->get('/platform/audit?search=Private')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
});

test('revoking a platform flag immediately denies the same authenticated session', function () {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->get('/platform')->assertOk();
    User::whereKey($admin->id)->update(['is_platform_admin' => false]);
    $this->get('/platform')->assertForbidden();
    expect(Gate::forUser($admin)->allows('platform-admin'))->toBeFalse();
});

test('a similarly named Spatie permission cannot bypass the platform middleware', function () {
    [$company, $owner] = platformCompanyOwner();
    Permission::create(['name' => 'platform-admin', 'guard_name' => 'web']);
    setPermissionsTeamId($company->id);
    $owner->givePermissionTo('platform-admin');
    setPermissionsTeamId(null);
    $this->actingAs($owner)->withSession(['company_id' => $company->id])->get('/platform')->assertForbidden();
    setPermissionsTeamId($company->id);
    $owner->unsetRelation('roles')->unsetRelation('permissions');
    expect(Gate::forUser($owner)->allows('platform-admin'))->toBeFalse();
    expect(Gate::forUser($owner)->allows('company.manage'))->toBeTrue();
    expect(Gate::forUser(User::factory()->platformAdmin()->create())->allows('platform-admin'))->toBeTrue();
    setPermissionsTeamId(null);
});

test('profile and company requests cannot escalate the platform flag', function () {
    [$company, $owner, $membership] = platformCompanyOwner();
    $this->actingAs($owner)->withSession(['company_id' => $company->id]);
    $this->patch('/settings/profile', ['name' => $owner->name, 'email' => $owner->email, 'is_platform_admin' => true])->assertSessionHasNoErrors();
    $this->put('/company', ['name' => $company->name, 'currency' => 'INR', 'timezone' => 'UTC', 'is_platform_admin' => true])->assertSessionHasNoErrors();
    $ownerRole = Role::where('company_id', $company->id)->where('name', 'Owner')->sole();
    $this->put('/members/'.$membership->id, ['role_ids' => [$ownerRole->id], 'branch_ids' => [], 'is_platform_admin' => true])->assertSessionHasNoErrors();
    expect($owner->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('an active platform administrator cannot bypass CLI revocation by deleting their account', function () {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->delete('/settings/profile', ['password' => 'password'])->assertInvalid(['password' => 'Revoke platform-admin access through the CLI']);
    expect($admin->fresh()->hasPlatformAccess())->toBeTrue();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('platform pages provide no web endpoints to mutate access or company state', function () {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->post('/platform/users', ['is_platform_admin' => true])->assertStatus(405);
    $this->delete('/platform/companies/1')->assertStatus(405);
    $this->post('/platform/impersonate/1')->assertNotFound();
});

test('platform search rejects invalid sort expressions and oversized search input', function () {
    $this->actingAs(User::factory()->platformAdmin()->create())->get('/platform/companies?sort=name;DROP%20TABLE%20users')->assertInvalid(['sort']);
    $this->get('/platform/users?search='.str_repeat('a', 161))->assertInvalid(['search']);
});
