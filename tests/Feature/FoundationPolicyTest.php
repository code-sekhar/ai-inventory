<?php

use App\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Membership;
use App\Models\StockLocation;
use App\Models\User;
use App\PermissionCatalog;
use App\Policies\CompanyPolicy;
use App\Policies\FoundationPolicy;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('company policy grants settings updates only to an Owner of the active company', function (string $roleName, bool $allowed) {
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    $member = Membership::factory()->for($company)->for($user)->create();
    setPermissionsTeamId($company->id);
    $user->assignRole(Role::where('company_id', $company->id)->where('name', $roleName)->sole());
    $context = new CompanyContext;
    $context->company = $company;
    $context->membership = $member;
    $policy = new CompanyPolicy($context);

    expect($policy->update($user, $company))->toBe($allowed);
    expect($policy->update($user, Company::factory()->create()))->toBeFalse();
    setPermissionsTeamId(null);
})->with([
    ['Owner', true], ['Manager', false], ['Cashier', false], ['Inventory Staff', false],
    ['Service Manager', false], ['Technician', false], ['Accountant', false],
]);

test('location policy requires company membership permission and explicit branch access', function () {
    $company = Company::factory()->create();
    app(PermissionCatalog::class)->seedCompany($company);
    $user = User::factory()->create();
    $member = Membership::factory()->for($company)->for($user)->create();
    $branch = Branch::factory()->for($company)->create();
    $location = StockLocation::factory()->for($branch)->create();
    setPermissionsTeamId($company->id);
    $user->assignRole(Role::where('company_id', $company->id)->where('name', 'Manager')->sole());
    $context = new CompanyContext;
    $context->company = $company;
    $context->membership = $member;
    $policy = new FoundationPolicy($context);

    expect($policy->manage($user, $location))->toBeFalse();
    $member->branches()->attach($branch, ['company_id' => $company->id]);
    expect($policy->manage($user, $location))->toBeTrue();
    expect($policy->manage($user, StockLocation::factory()->create()))->toBeFalse();
    $context->membership = null;
    expect($policy->manage($user, $location))->toBeFalse();
    setPermissionsTeamId(null);
});
