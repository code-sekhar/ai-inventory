<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\StockLocation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use App\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    setPermissionsTeamId(null);
});

function foundationMember(Company $company, User $user, string $role, array $branchIds = []): Membership
{
    $membership = Membership::factory()->for($company)->for($user)->create();
    $membership->branches()->syncWithPivotValues($branchIds, ['company_id' => $company->id]);
    $previous = getPermissionsTeamId();
    setPermissionsTeamId($company->id);
    $user->unsetRelation('roles')->unsetRelation('permissions');
    $user->assignRole(Role::where('company_id', $company->id)->where('name', $role)->firstOrFail());
    setPermissionsTeamId($previous);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    return $membership;
}

function foundationWorkspace(string $role = 'Owner'): array
{
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    $branch = Branch::factory()->for($company)->create();
    $membership = foundationMember($company, $user, $role, [$branch->id]);
    test()->actingAs($user)->withSession(['company_id' => $company->id]);

    return [$company, $user, $branch, $membership];
}

function foundationRole(Company $company, string $name): Role
{
    return Role::where('company_id', $company->id)->where('name', $name)->firstOrFail();
}

test('foundation screens redirect unauthenticated visitors to login', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/dashboard', '/workspace/branches', '/workspace/members', '/workspace/roles', '/workspace/invitations', '/workspace/company', '/workspace/audit']);

test('company onboarding creates an isolated Owner and default branch and location', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/companies', [
        'name' => 'Circuit Shop', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata',
        'is_platform_admin' => true, 'company_id' => 999,
    ])->assertRedirect('/dashboard')->assertSessionHasNoErrors();

    $company = Company::where('name', 'Circuit Shop')->sole();
    $this->assertDatabaseHas('memberships', ['company_id' => $company->id, 'user_id' => $user->id]);
    $this->assertDatabaseHas('branches', ['company_id' => $company->id, 'code' => 'MAIN']);
    $this->assertDatabaseHas('stock_locations', ['company_id' => $company->id, 'code' => 'MAIN']);
    $this->assertDatabaseHas('model_has_roles', ['company_id' => $company->id, 'model_id' => $user->id, 'role_id' => foundationRole($company, 'Owner')->id]);
    $this->assertDatabaseHas('audit_logs', ['company_id' => $company->id, 'event' => 'company.created']);
    expect($user->fresh()->is_platform_admin)->toBeFalse();
    expect(Gate::forUser($user)->allows('platform-admin'))->toBeFalse();
    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('stats.branches', 1)->where('stats.locations', 1)->where('stats.members', 1)->where('stats.invitations', 0));
});

test('onboarding rejects missing business details without creating records', function () {
    $this->actingAs(User::factory()->create())->post('/companies', [])->assertInvalid(['name', 'currency', 'timezone']);
    $this->assertDatabaseCount('companies', 0);
    $this->assertDatabaseCount('audit_logs', 0);
});

test('each foundation screen renders for an authorised Owner', function (string $section) {
    foundationWorkspace();
    $this->get('/workspace/'.$section)->assertOk()->assertInertia(fn (Assert $page) => $page->component('workspace/index')->where('section', $section));
})->with(['branches', 'locations', 'members', 'roles', 'invitations', 'company', 'audit']);

test('non-administrative roles cannot change company settings', function (string $role) {
    [$company] = foundationWorkspace($role);
    $name = $company->name;

    $this->put('/company', ['name' => 'Forged', 'currency' => 'USD', 'timezone' => 'UTC'])->assertForbidden();
    $this->get('/workspace/company')->assertForbidden();
    expect($company->fresh()->name)->toBe($name);
})->with(['Manager', 'Cashier', 'Inventory Staff', 'Service Manager', 'Technician', 'Accountant']);

test('company settings save validated fields with before and after audit details', function () {
    [$company, $user] = foundationWorkspace();
    $this->put('/company', ['name' => 'New company name', 'currency' => 'USD', 'timezone' => 'UTC', 'email' => 'SHOP@example.com', 'is_platform_admin' => true, 'company_id' => 999])->assertSessionHasNoErrors()->assertRedirect();
    expect($company->fresh()->name)->toBe('New company name');
    expect($company->fresh()->email)->toBe('shop@example.com');
    expect($user->fresh()->is_platform_admin)->toBeFalse();
    $audit = AuditLog::where('event', 'company.updated')->sole();
    expect($audit->changes['after'])->not->toHaveKeys(['company_id', 'is_platform_admin']);
});

test('switching companies clears branch and stale permissions on the same authenticated user', function () {
    [$company, $user, $branch] = foundationWorkspace();
    $other = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($other);
    foundationMember($other, $user, 'Cashier');
    $this->withSession(['branch_id' => $branch->id]);
    $this->get('/workspace/company')->assertOk();

    $this->post('/context', ['company_id' => $other->id])->assertRedirect('/dashboard')->assertSessionMissing('branch_id');
    $this->get('/workspace/company')->assertForbidden();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('workspace.company.id', $other->id)->where('workspace.roles.0', 'Cashier')->where('workspace.branch', null)->where('stats.members', null));
    $this->post('/context', ['company_id' => $company->id])->assertRedirect('/dashboard');
    $this->get('/workspace/company')->assertOk();
});

test('forged company and inaccessible branch switches leave the active context unchanged', function () {
    [$company, , $branch] = foundationWorkspace('Manager');
    $otherCompany = Company::factory()->create();
    $inaccessible = Branch::factory()->for($company)->create();
    $this->post('/context', ['company_id' => $otherCompany->id])->assertInvalid(['company_id']);
    $this->post('/context', ['company_id' => $company->id, 'branch_id' => $inaccessible->id])->assertInvalid(['branch_id' => 'This branch is unavailable or outside your access.']);
    $this->post('/context', ['company_id' => $company->id, 'branch_id' => $branch->id])->assertSessionHasNoErrors()->assertSessionHas('branch_id', $branch->id);
});

test('revoked memberships clear the active context on the next request', function () {
    [, , , $membership] = foundationWorkspace('Cashier');
    $membership->delete();
    $this->get('/dashboard')->assertOk()->assertSessionMissing('company_id')->assertInertia(fn (Assert $page) => $page->where('workspace.company', null)->where('workspace.permissions', [])->where('stats', null));
});

test('cross-company update and delete identifiers do not disclose records', function (string $resource) {
    [$company] = foundationWorkspace();
    $other = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($other);
    $branch = Branch::factory()->for($other)->create();
    $target = match ($resource) {
        'branches' => $branch,
        'locations' => StockLocation::factory()->for($branch)->create(),
        'members' => Membership::factory()->for($other)->create(),
        'roles' => foundationRole($other, 'Cashier'),
        'invitations' => Invitation::factory()->for($other)->create(),
    };
    $this->delete('/'.$resource.'/'.$target->id)->assertNotFound();
    $this->assertModelExists($target);
    $this->assertDatabaseMissing('audit_logs', ['company_id' => $company->id, 'event' => 'role.deleted']);
})->with(['branches', 'locations', 'members', 'roles', 'invitations']);

test('branch CRUD normalises codes and records audits', function () {
    [$company] = foundationWorkspace();
    $this->post('/branches', ['name' => 'Service Centre', 'code' => 'svc', 'is_active' => true, 'company_id' => 999])->assertSessionHasNoErrors();
    $branch = Branch::where('company_id', $company->id)->where('code', 'SVC')->sole();
    $this->put('/branches/'.$branch->id, ['name' => 'Service desk', 'code' => 'svc', 'is_active' => false])->assertSessionHasNoErrors();
    expect($branch->fresh()->name)->toBe('Service desk');
    $this->delete('/branches/'.$branch->id)->assertSessionHasNoErrors();
    $this->assertModelMissing($branch);
    $this->assertDatabaseHas('audit_logs', ['event' => 'branch.created', 'company_id' => $company->id]);
    $this->assertDatabaseHas('audit_logs', ['event' => 'branch.deleted', 'company_id' => $company->id]);
});

test('the last active branch and branches containing locations are protected', function () {
    [$company, , $branch] = foundationWorkspace();
    $this->delete('/branches/'.$branch->id)->assertInvalid(['action']);
    $this->put('/branches/'.$branch->id, ['name' => $branch->name, 'code' => $branch->code, 'is_active' => false])->assertInvalid(['is_active']);
    $other = Branch::factory()->for($company)->create();
    StockLocation::factory()->for($other)->create();
    $this->delete('/branches/'.$other->id)->assertInvalid(['action']);
    $this->assertModelExists($branch);
    $this->assertModelExists($other);
});

test('unauthorised branch records stay out of queries and cannot be changed', function () {
    [$company, , $allowed] = foundationWorkspace('Manager');
    $hidden = Branch::factory()->for($company)->create(['name' => 'Restricted warehouse']);
    $location = StockLocation::factory()->for($hidden)->create();
    $this->get('/workspace/branches')->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $allowed->id));
    $this->get('/workspace/locations')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
    $this->put('/branches/'.$hidden->id, ['name' => 'Forged', 'code' => $hidden->code, 'is_active' => true])->assertForbidden();
    $this->delete('/locations/'.$location->id)->assertForbidden();
    $this->post('/locations', ['name' => 'Forged', 'code' => 'BAD', 'branch_id' => $hidden->id, 'is_active' => true])->assertForbidden();
});

test('stock locations can be created edited and deleted only in an allowed company branch', function () {
    [$company, , $branch] = foundationWorkspace();
    $this->post('/locations', ['name' => 'Repair parts', 'code' => 'parts', 'branch_id' => $branch->id, 'is_active' => true])->assertSessionHasNoErrors();
    $location = StockLocation::where('company_id', $company->id)->where('code', 'PARTS')->sole();
    $this->put('/locations/'.$location->id, ['name' => 'Parts shelf', 'code' => 'parts', 'branch_id' => $branch->id, 'is_active' => false])->assertSessionHasNoErrors();
    expect($location->fresh()->name)->toBe('Parts shelf');
    $this->delete('/locations/'.$location->id)->assertSessionHasNoErrors();
    $this->assertModelMissing($location);
    $this->assertDatabaseHas('audit_logs', ['event' => 'location.deleted', 'subject' => 'Parts shelf']);
});

test('a forged location branch and duplicate codes produce validation errors', function () {
    [$company, , $branch] = foundationWorkspace();
    $otherBranch = Branch::factory()->create();
    $this->post('/locations', ['name' => 'Forged', 'code' => 'X', 'branch_id' => $otherBranch->id, 'is_active' => true])->assertInvalid(['branch_id']);
    $this->post('/branches', ['name' => 'Duplicate', 'code' => mb_strtolower($branch->code), 'is_active' => true])->assertInvalid(['code']);
    $this->assertDatabaseCount('stock_locations', 0);
});

test('search status filtering sorting and pagination remain company-scoped', function () {
    [$company, , $branch] = foundationWorkspace();
    Branch::factory()->for($company)->count(12)->create(['is_active' => false]);
    Branch::factory()->create(['name' => 'Unrelated company branch']);
    $this->get('/workspace/branches?sort=oldest')->assertInertia(fn (Assert $page) => $page->where('records.total', 13)->has('records.data', 10)->where('records.data.0.id', $branch->id));
    $this->get('/workspace/branches?status=active')->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.id', $branch->id));
    $this->get('/workspace/branches?search=Unrelated&sort=name;DROP%20TABLE%20branches')->assertInertia(fn (Assert $page) => $page->where('records.total', 0)->where('filters.sort', 'newest'));
    $this->assertModelExists($branch);
});

test('a member can hold multiple roles and no branches without gaining platform authority', function () {
    [$company, , , $owner] = foundationWorkspace();
    $staff = User::factory()->create();
    $membership = foundationMember($company, $staff, 'Cashier');
    $ids = [foundationRole($company, 'Cashier')->id, foundationRole($company, 'Technician')->id];
    $this->put('/members/'.$membership->id, ['role_ids' => $ids, 'branch_ids' => [], 'is_platform_admin' => true])->assertSessionHasNoErrors();
    expect(DB::table('model_has_roles')->where('company_id', $company->id)->where('model_id', $staff->id)->count())->toBe(2);
    expect($staff->fresh()->is_platform_admin)->toBeFalse();
    $this->delete('/members/'.$membership->id)->assertSessionHasNoErrors();
    $this->assertModelMissing($membership);
    $this->assertModelExists($staff);
    $this->assertModelExists($owner);
    expect(DB::table('model_has_roles')->where('company_id', $company->id)->where('model_id', $staff->id)->exists())->toBeFalse();
});

test('a Manager cannot promote a member to Owner or remove an Owner', function () {
    [$company, , , $manager] = foundationWorkspace('Manager');
    $owner = foundationMember($company, User::factory()->create(), 'Owner');
    $this->put('/members/'.$manager->id, ['role_ids' => [foundationRole($company, 'Owner')->id], 'branch_ids' => []])->assertInvalid(['role_ids']);
    $this->delete('/members/'.$owner->id)->assertInvalid(['role_ids']);
    $this->assertModelExists($owner);
});

test('the last Owner cannot be demoted removed or bypassed through account deletion', function () {
    [$company, $user, , $membership] = foundationWorkspace();
    $this->put('/members/'.$membership->id, ['role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => []])->assertInvalid(['role_ids' => 'The last company Owner cannot be removed or demoted.']);
    $this->delete('/members/'.$membership->id)->assertInvalid(['role_ids']);
    $this->delete('/settings/profile', ['password' => 'password'])->assertInvalid(['password']);
    $this->assertModelExists($membership);
    $this->assertModelExists($user);
});

test('an Owner may step down after assigning another Owner', function () {
    [$company, , , $membership] = foundationWorkspace();
    foundationMember($company, User::factory()->create(), 'Owner');
    $this->put('/members/'.$membership->id, ['role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => []])->assertSessionHasNoErrors();
    $this->get('/workspace/company')->assertForbidden();
});

test('custom roles support CRUD while built-in and assigned roles are protected', function () {
    [$company] = foundationWorkspace();
    $this->post('/roles', ['name' => 'Counter assistant', 'permissions' => ['dashboard.view', 'products.view']])->assertSessionHasNoErrors();
    $role = foundationRole($company, 'Counter assistant');
    $this->put('/roles/'.$role->id, ['name' => 'Senior counter', 'permissions' => ['dashboard.view']])->assertSessionHasNoErrors();
    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['dashboard.view']);
    $this->delete('/roles/'.$role->id)->assertSessionHasNoErrors();
    $this->assertModelMissing($role);
    $this->delete('/roles/'.foundationRole($company, 'Owner')->id)->assertInvalid(['action']);
    $this->put('/roles/'.foundationRole($company, 'Cashier')->id, ['name' => 'Changed built in', 'permissions' => []])->assertInvalid(['name']);
});

test('custom administrators cannot grant permissions outside their authority', function () {
    [$company, $user] = foundationWorkspace('Cashier');
    $custom = Role::create(['company_id' => $company->id, 'name' => 'Access assistant', 'guard_name' => 'web']);
    $custom->syncPermissions(['dashboard.view', 'roles.manage']);
    setPermissionsTeamId($company->id);
    $user->syncRoles([$custom]);
    setPermissionsTeamId(null);
    $this->post('/roles', ['name' => 'Escalation', 'permissions' => ['company.manage']])->assertInvalid(['permissions']);
    $this->post('/roles', ['name' => 'Platform Admin', 'permissions' => ['platform-admin']])->assertInvalid(['permissions.0']);
    $this->assertDatabaseMissing('roles', ['company_id' => $company->id, 'name' => 'Escalation']);
});

test('cross-company role and branch grants are rejected', function () {
    [$company, , , $member] = foundationWorkspace();
    $other = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($other);
    $otherBranch = Branch::factory()->for($other)->create();
    $this->put('/members/'.$member->id, ['role_ids' => [foundationRole($other, 'Owner')->id], 'branch_ids' => []])->assertInvalid(['role_ids.0']);
    $this->put('/members/'.$member->id, ['role_ids' => [foundationRole($company, 'Owner')->id], 'branch_ids' => [$otherBranch->id]])->assertInvalid(['branch_ids.0']);
});

test('invitations email a hashed single-use token and accept only the addressed account', function () {
    [$company, $owner, $branch] = foundationWorkspace();
    $staff = User::factory()->unverified()->create(['email' => 'staff@example.com']);
    Notification::fake();
    $this->post('/invitations', ['email' => 'STAFF@example.com', 'role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => [$branch->id]])->assertSessionHasNoErrors();
    $sent = Notification::sent(new AnonymousNotifiable, CompanyInvitationNotification::class)->sole();
    Notification::assertSentOnDemand(CompanyInvitationNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'staff@example.com');
    $invitation = Invitation::where('email', 'staff@example.com')->sole();
    expect($invitation->token_hash)->toBe(hash('sha256', $sent->token));
    expect($invitation->toArray())->not->toHaveKey('token_hash');
    $this->get('/invitations/accept/'.$sent->token)->assertForbidden();
    $this->post('/invitations/accept/'.$sent->token)->assertForbidden();
    $this->actingAs($staff)->get('/invitations/accept/'.$sent->token)->assertOk();
    $this->post('/invitations/accept/'.$sent->token)->assertRedirect('/dashboard')->assertSessionHasNoErrors();
    $this->assertDatabaseHas('memberships', ['company_id' => $company->id, 'user_id' => $staff->id]);
    expect($staff->fresh()->email_verified_at)->not->toBeNull();
    $this->post('/invitations/accept/'.$sent->token)->assertGone();
    $this->assertDatabaseHas('audit_logs', ['event' => 'invitation.accepted', 'actor_id' => $staff->id]);
});

test('expired revoked and consumed invitations cannot be accepted', function (string $state) {
    [$company, $owner] = foundationWorkspace();
    $this->freezeTime();
    $staff = User::factory()->create();
    $invitation = Invitation::factory()->for($company)->create([
        'invited_by' => $owner->id, 'email' => $staff->email, 'token_hash' => hash('sha256', 'test-token'),
        'role_ids' => [foundationRole($company, 'Cashier')->id],
        ...match ($state) {
            'expired' => ['expires_at' => now()->subMinute()], 'revoked' => ['revoked_at' => now()], 'consumed' => ['accepted_at' => now()]
        },
    ]);
    $this->actingAs($staff)->post('/invitations/accept/test-token')->assertGone();
    $this->assertDatabaseMissing('memberships', ['company_id' => $company->id, 'user_id' => $staff->id]);
})->with(['expired', 'revoked', 'consumed']);

test('invitation acceptance rechecks the inviter membership and permissions', function () {
    [$company, $owner] = foundationWorkspace();
    $staff = User::factory()->create();
    Invitation::factory()->for($company)->create(['invited_by' => $owner->id, 'email' => $staff->email, 'token_hash' => hash('sha256', 'test-token'), 'role_ids' => [foundationRole($company, 'Cashier')->id]]);
    DB::table('model_has_roles')->where('company_id', $company->id)->where('model_id', $owner->id)->delete();
    $this->actingAs($staff)->post('/invitations/accept/test-token')->assertGone();
    $this->assertDatabaseMissing('memberships', ['company_id' => $company->id, 'user_id' => $staff->id]);
});

test('reinviting rotates the token and revoking prevents acceptance', function () {
    [$company] = foundationWorkspace();
    Notification::fake();
    $data = ['email' => 'staff@example.com', 'role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => []];
    $this->post('/invitations', $data)->assertSessionHasNoErrors();
    $oldToken = Notification::sent(new AnonymousNotifiable, CompanyInvitationNotification::class)->first()->token;
    $this->post('/invitations', $data)->assertSessionHasNoErrors();
    $this->get('/invitations/accept/'.$oldToken)->assertNotFound();
    $invitation = Invitation::where('email', $data['email'])->sole();
    $this->delete('/invitations/'.$invitation->id)->assertSessionHasNoErrors();
    expect($invitation->fresh()->revoked_at)->not->toBeNull();
});

test('Managers cannot invite Owners or grant inaccessible branches', function () {
    [$company] = foundationWorkspace('Manager');
    Notification::fake();
    $hidden = Branch::factory()->for($company)->create();
    $this->post('/invitations', ['email' => 'staff@example.com', 'role_ids' => [foundationRole($company, 'Owner')->id], 'branch_ids' => []])->assertInvalid(['role_ids']);
    $this->post('/invitations', ['email' => 'staff@example.com', 'role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => [$hidden->id]])->assertInvalid(['branch_ids']);
    Notification::assertNothingSent();
    $this->assertDatabaseCount('invitations', 0);
});

test('audit history contains only active-company changes', function () {
    [$company, $user] = foundationWorkspace();
    AuditLog::factory()->for($company)->create(['actor_id' => $user->id, 'subject' => 'Visible']);
    AuditLog::factory()->create(['subject' => 'Hidden']);
    $this->get('/workspace/audit')->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.subject', 'Visible'));
});

test('cross-company update identifiers cannot mutate foreign records', function (string $resource) {
    [$company, , $allowedBranch] = foundationWorkspace();
    $other = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($other);
    $foreignBranch = Branch::factory()->for($other)->create();
    [$target, $payload] = match ($resource) {
        'branches' => [$foreignBranch, ['name' => 'Forged update', 'code' => 'FORGED', 'is_active' => true]],
        'locations' => [StockLocation::factory()->for($foreignBranch)->create(), ['name' => 'Forged update', 'code' => 'FORGED', 'branch_id' => $allowedBranch->id, 'is_active' => true]],
        'members' => [Membership::factory()->for($other)->create(), ['role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => []]],
        'roles' => [foundationRole($other, 'Cashier'), ['name' => 'Forged update', 'permissions' => []]],
    };
    $before = $target->refresh()->getAttributes();

    $this->put('/'.$resource.'/'.$target->id, $payload)->assertNotFound();

    expect($target->fresh()->getAttributes())->toBe($before);
})->with(['branches', 'locations', 'members', 'roles']);

test('an assigned custom role and a role in a pending invitation cannot be deleted', function () {
    [$company] = foundationWorkspace();
    $assigned = Role::create(['company_id' => $company->id, 'name' => 'Assigned role', 'guard_name' => 'web']);
    foundationMember($company, User::factory()->create(), 'Assigned role');
    $pending = Role::create(['company_id' => $company->id, 'name' => 'Pending role', 'guard_name' => 'web']);
    Notification::fake();
    $this->post('/invitations', ['email' => 'pending@example.com', 'role_ids' => [$pending->id], 'branch_ids' => []])->assertSessionHasNoErrors();

    $this->delete('/roles/'.$assigned->id)->assertInvalid(['action']);
    $this->delete('/roles/'.$pending->id)->assertInvalid(['action']);
    $this->assertModelExists($assigned);
    $this->assertModelExists($pending);
});

test('platform and built-in role names cannot be used to disguise custom company roles', function (string $name) {
    foundationWorkspace();
    $this->post('/roles', ['name' => $name, 'permissions' => []])->assertInvalid(['name']);
})->with(['Platform Admin', 'platform-admin', 'owner']);

test('registration resumes the intended invitation without granting a company role', function () {
    $this->withSession(['url.intended' => url('/invitations/accept/invited-token')]);
    $this->post('/register', [
        'name' => 'Invited staff', 'email' => 'staff@example.com',
        'password' => 'password', 'password_confirmation' => 'password', 'is_platform_admin' => true,
    ])->assertRedirect('/invitations/accept/invited-token');
    $this->assertDatabaseCount('memberships', 0);
    $this->assertDatabaseCount('model_has_roles', 0);
    expect(User::where('email', 'staff@example.com')->sole()->is_platform_admin)->toBeFalse();
});

test('former invitation senders receive validation feedback instead of a foreign-key error on account deletion', function () {
    $sender = User::factory()->create();
    Invitation::factory()->create(['invited_by' => $sender->id]);
    $this->actingAs($sender)->delete('/settings/profile', ['password' => 'password'])->assertInvalid(['password' => 'This account is retained as an invitation sender.']);
    $this->assertModelExists($sender);
});

test('invitation links are never queued for a log mailer or a failover containing one', function (string $mailer) {
    [$company] = foundationWorkspace();
    config(['mail.default' => $mailer]);
    Notification::fake();

    $this->post('/invitations', ['email' => 'staff@example.com', 'role_ids' => [foundationRole($company, 'Cashier')->id], 'branch_ids' => []])->assertInvalid(['email' => 'Configure SMTP or another private mail transport']);

    Notification::assertNothingSent();
    $this->assertDatabaseCount('invitations', 0);
})->with(['log', 'failover']);

test('permission seeding is repeatable and never creates a demo login', function () {
    $company = Company::factory()->create();
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('users', 0);
    expect(Role::where('company_id', $company->id)->count())->toBe(7);
    expect(Role::where('company_id', $company->id)->where('name', 'Owner')->sole()->permissions)->not->toBeEmpty();
});
