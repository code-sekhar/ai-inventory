<?php

namespace App\Http\Controllers;

use App\CompanyContext;
use App\FoundationService;
use App\Http\Requests\FoundationRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\CustomerCollection;
use App\Models\InventoryBalance;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\PosCart;
use App\Models\PurchaseOrder;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\ServiceJob;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\SupplierPayment;
use App\Notifications\CompanyInvitationNotification;
use App\PermissionCatalog;
use App\WorkspaceOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class FoundationController extends Controller
{
    public function __construct(private CompanyContext $context, private FoundationService $foundation) {}

    public function dashboard(Request $request): Response|RedirectResponse
    {
        if (! $this->context->company) {
            $companies = $request->user()->companies()->get(['companies.id']);
            if ($companies->count() === 1) {
                $request->session()->put('company_id', $companies->first()->id);

                return to_route('dashboard');
            }
            if ($companies->isEmpty() && $request->user()->hasPlatformAccess() && $request->query('workspace') !== 'start') {
                return to_route('platform.dashboard');
            }

            return Inertia::render('dashboard', ['stats' => null, 'activity' => [], 'overview' => null]);
        }
        Gate::authorize('dashboard.view');
        $branches = $this->context->branches($request->user())->pluck('id');

        return Inertia::render('dashboard', [
            'overview' => app(WorkspaceOverview::class)->read($request),
            'stats' => [
                'branches' => $branches->count(),
                'locations' => StockLocation::where('company_id', $this->context->id())->whereIn('branch_id', $branches)->count(),
                'members' => $request->user()->can('members.manage') ? Membership::where('company_id', $this->context->id())->count() : null,
                'invitations' => $request->user()->can('invitations.manage') ? Invitation::where('company_id', $this->context->id())->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count() : null,
            ],
            'activity' => $request->user()->can('audit.view') ? AuditLog::with('actor:id,name')->where('company_id', $this->context->id())->forBranchAccess($branches)->latest('id')->limit(6)->get() : [],
        ]);
    }

    public function index(Request $request, string $section): Response
    {
        $permissions = ['branches' => 'branches.manage', 'locations' => 'locations.manage', 'members' => 'members.manage', 'roles' => 'roles.manage', 'invitations' => 'invitations.manage', 'company' => 'company.manage', 'audit' => 'audit.view'];
        $companyId = $this->context->id();
        Gate::authorize($permissions[$section]);
        $branchIds = $this->context->branches($request->user())->pluck('id');
        $query = match ($section) {
            'branches' => Branch::where('company_id', $companyId)->whereIn('id', $branchIds),
            'locations' => StockLocation::with('branch:id,name')->where('company_id', $companyId)->whereIn('branch_id', $branchIds),
            'members' => Membership::with(['user.roles.permissions', 'branches:id'])->where('company_id', $companyId),
            'roles' => Role::with('permissions:id,name')->where('company_id', $companyId),
            'invitations' => Invitation::where('company_id', $companyId),
            'audit' => AuditLog::with('actor:id,name')->where('company_id', $companyId)->forBranchAccess($branchIds),
            default => null,
        };
        $search = mb_substr((string) $request->query('search', ''), 0, 160);
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '';
        $sort = in_array($request->query('sort'), ['oldest', 'newest'], true) ? $request->query('sort') : 'newest';
        if ($query && $search !== '') {
            match ($section) {
                'members' => $query->whereHas('user', fn ($q) => $q->where(fn ($nested) => $nested->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'))),
                'invitations' => $query->where('email', 'like', '%'.$search.'%'),
                'audit' => $query->where(fn ($q) => $q->where('event', 'like', '%'.$search.'%')->orWhere('subject', 'like', '%'.$search.'%')),
                default => $query->where('name', 'like', '%'.$search.'%'),
            };
        }
        if ($query && in_array($section, ['branches', 'locations'], true) && $status) {
            $query->where('is_active', $status === 'active');
        }
        $records = $query?->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')->paginate(10)->withQueryString();
        if ($section === 'members') {
            $records->through(fn (Membership $member) => [
                'id' => $member->id, 'name' => $member->user->name, 'email' => $member->user->email,
                'roles' => $member->user->roles->map->only(['id', 'name']),
                'role_ids' => $member->user->roles->pluck('id'), 'branch_ids' => $member->branches->pluck('id'),
                'can_manage' => $this->foundation->canManageMember($request->user(), $member, $branchIds),
            ]);
        }

        return Inertia::render('workspace/index', [
            'section' => $section, 'records' => $records,
            'filters' => ['search' => $search, 'status' => $status, 'sort' => $sort],
            'company' => $this->context->company,
            'branches' => $this->context->branches($request->user())->orderBy('name')->get(['id', 'name', 'is_active']),
            'roles' => in_array($section, ['members', 'invitations'], true) ? Role::with('permissions:id,name')->where('company_id', $companyId)->orderBy('name')->get() : [],
            'permissionGroups' => $section === 'roles' ? PermissionCatalog::GROUPS : [],
            'builtInRoles' => PermissionCatalog::ROLES,
            'mailReady' => CompanyInvitationNotification::hasSafeMailTransport(),
        ]);
    }

    public function createCompany(FoundationRequest $request): RedirectResponse
    {
        $company = $this->foundation->createCompany($request->user(), $request->validated());
        $request->session()->put('company_id', $company->id);
        $request->session()->forget('branch_id');

        return to_route('dashboard')->with('success', 'Company created. Your main branch and stock location are ready.');
    }

    public function switchContext(FoundationRequest $request): RedirectResponse
    {
        $companyId = (int) $request->validated('company_id');
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($companyId);
        $user = $request->user()->unsetRelation('roles')->unsetRelation('permissions');
        $branchId = $request->validated('branch_id');
        if ($branchId) {
            $membership = Membership::where('company_id', $companyId)->where('user_id', $user->id)->firstOrFail();
            $branch = Branch::where('company_id', $companyId)->where('is_active', true)->whereKey($branchId)->first();
            $allowed = $branch && ($user->hasRole('Owner') || $membership->branches()->whereKey($branchId)->exists());
            if (! $allowed) {
                setPermissionsTeamId($previousTeam);
                throw ValidationException::withMessages(['branch_id' => 'This branch is unavailable or outside your access.']);
            }
        }
        $request->session()->put('company_id', $companyId);
        $request->session()->forget('branch_id');
        if ($branchId) {
            $request->session()->put('branch_id', (int) $branchId);
        }
        $user->unsetRelation('roles')->unsetRelation('permissions');
        setPermissionsTeamId($previousTeam);

        return to_route('dashboard')->with('success', 'Workspace switched.');
    }

    public function updateCompany(FoundationRequest $request): RedirectResponse
    {
        Gate::authorize('update', $this->context->company);
        $this->foundation->change($request->user(), 'company.manage', function () use ($request) {
            if ($request->validated('currency') !== $this->context->company->currency && Schema::hasTable('purchase_orders') && (PurchaseOrder::where('company_id', $this->context->id())->exists() || SupplierPayment::where('company_id', $this->context->id())->exists())) {
                throw ValidationException::withMessages(['currency' => 'Company currency cannot change after purchasing or supplier payment records.']);
            }
            if ($request->validated('currency') !== $this->context->company->currency && Schema::hasTable('stock_documents') && StockDocument::where('company_id', $this->context->id())->where('state', 'posted')->exists()) {
                throw ValidationException::withMessages(['currency' => 'Company currency cannot change after posted inventory history.']);
            }
            if ($request->validated('currency') !== $this->context->company->currency && Schema::hasTable('sales_invoices') && (SalesInvoice::where('company_id', $this->context->id())->exists() || CustomerCollection::where('company_id', $this->context->id())->exists() || RegisterSession::where('company_id', $this->context->id())->exists())) {
                throw ValidationException::withMessages(['currency' => 'Company currency cannot change after sales, collection or register history.']);
            }
            if ($request->validated('currency') !== $this->context->company->currency && Schema::hasTable('service_jobs') && ServiceJob::where('company_id', $this->context->id())->exists()) {
                throw ValidationException::withMessages(['currency' => 'Currency cannot change after service job history.']);
            }
            $before = $this->context->company->only(array_keys($request->validated()));
            $this->context->company->update($request->validated());
            $this->foundation->audit($request->user(), 'company.updated', $this->context->company->name, ['before' => $before, 'after' => $request->validated()]);
        });

        return back()->with('success', 'Company settings saved.');
    }

    public function saveBranch(FoundationRequest $request, ?int $id = null): RedirectResponse
    {
        $this->foundation->change($request->user(), 'branches.manage', function () use ($request, $id) {
            $branch = $id ? Branch::where('company_id', $this->context->id())->findOrFail($id) : new Branch(['company_id' => $this->context->id()]);
            if ($id) {
                Gate::authorize('manageBranch', [$this->context->company, $branch]);
            }
            if ($id && ! $request->boolean('is_active') && ! Branch::where('company_id', $this->context->id())->where('is_active', true)->where('id', '!=', $id)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Keep at least one active branch.']);
            }
            $before = $branch->getAttributes();
            $branch->fill($request->validated())->save();
            if (! $id) {
                $this->context->membership->branches()->syncWithoutDetaching([$branch->id => ['company_id' => $this->context->id()]]);
            }
            $this->foundation->audit($request->user(), $id ? 'branch.updated' : 'branch.created', $branch->name, ['before' => $before, 'after' => $request->validated()]);
        });

        return back()->with('success', 'Branch saved.');
    }

    public function deleteBranch(FoundationRequest $request, int $id): RedirectResponse
    {
        $this->foundation->change($request->user(), 'branches.manage', function () use ($request, $id) {
            $branch = Branch::where('company_id', $this->context->id())->findOrFail($id);
            Gate::authorize('manageBranch', [$this->context->company, $branch]);
            if (Schema::hasTable('supplier_payments') && SupplierPayment::where('company_id', $this->context->id())->where('branch_id', $id)->exists()) {
                throw ValidationException::withMessages(['action' => 'This branch has supplier payment history. Deactivate it instead.']);
            }
            if (Schema::hasTable('cash_registers') && (CashRegister::where('branch_id', $id)->exists() || CustomerCollection::where('branch_id', $id)->exists())) {
                throw ValidationException::withMessages(['action' => 'This branch has sales/cash records. Deactivate it instead.']);
            }
            if ($branch->locations()->exists() || ($branch->is_active && ! Branch::where('company_id', $this->context->id())->where('is_active', true)->where('id', '!=', $id)->exists())) {
                throw ValidationException::withMessages(['action' => 'Remove this branch’s locations first and keep at least one active branch.']);
            }
            $this->foundation->audit($request->user(), 'branch.deleted', $branch->name, $branch->toArray());
            $branch->delete();
        });

        return back()->with('success', 'Branch deleted.');
    }

    public function saveLocation(FoundationRequest $request, ?int $id = null): RedirectResponse
    {
        $this->foundation->change($request->user(), 'locations.manage', function () use ($request, $id) {
            $location = $id ? StockLocation::where('company_id', $this->context->id())->findOrFail($id) : new StockLocation(['company_id' => $this->context->id()]);
            if ($id) {
                Gate::authorize('manage', $location);
            }
            abort_unless($this->context->canAccessBranch($request->user(), (int) $request->validated('branch_id')), 403);
            $before = $location->getAttributes();
            if ($id && $location->branch_id !== (int) $request->validated('branch_id') && Schema::hasTable('sales_invoices') && (SalesInvoice::where('location_id', $id)->exists() || PosCart::where('location_id', $id)->exists())) {
                throw ValidationException::withMessages(['branch_id' => 'A location with sales or held carts cannot change branch.']);
            }
            $location->fill($request->validated())->save();
            $this->foundation->audit($request->user(), $id ? 'location.updated' : 'location.created', $location->name, ['before' => $before, 'after' => $request->validated()]);
        });

        return back()->with('success', 'Stock location saved.');
    }

    public function deleteLocation(FoundationRequest $request, int $id): RedirectResponse
    {
        $this->foundation->change($request->user(), 'locations.manage', function () use ($request, $id) {
            $location = StockLocation::where('company_id', $this->context->id())->findOrFail($id);
            Gate::authorize('manage', $location);
            if (Schema::hasTable('sales_invoices') && (SalesInvoice::where('location_id', $id)->exists() || PosCart::where('location_id', $id)->exists())) {
                throw ValidationException::withMessages(['action' => 'This location has sales or held-cart history. Deactivate it instead.']);
            }
            if (Schema::hasTable('purchase_orders') && PurchaseOrder::where('company_id', $this->context->id())->where('location_id', $location->id)->exists()) {
                throw ValidationException::withMessages(['action' => 'This location has purchasing history. Deactivate it instead.']);
            }
            if (Schema::hasTable('stock_documents') && (StockDocument::where('location_id', $location->id)->exists() || InventoryBalance::where('location_id', $location->id)->exists())) {
                throw ValidationException::withMessages(['action' => 'This location has inventory history. Deactivate it instead.']);
            }
            $this->foundation->audit($request->user(), 'location.deleted', $location->name, $location->toArray());
            $location->delete();
        });

        return back()->with('success', 'Stock location deleted.');
    }

    public function saveMember(FoundationRequest $request, int $id): RedirectResponse
    {
        $this->foundation->change($request->user(), 'members.manage', function () use ($request, $id) {
            $member = Membership::where('company_id', $this->context->id())->findOrFail($id);
            Gate::authorize('manage', $member);
            $this->foundation->changeMember($request->user(), $member, $request->isMethod('delete') ? null : $request->validated());
        });

        return back()->with('success', 'Membership updated.');
    }

    public function saveRole(FoundationRequest $request, ?int $id = null): RedirectResponse
    {
        $this->foundation->change($request->user(), 'roles.manage', function () use ($request, $id) {
            $role = $id ? Role::where('company_id', $this->context->id())->findOrFail($id) : new Role(['company_id' => $this->context->id(), 'guard_name' => 'web']);
            if ($id) {
                Gate::authorize('manage', $role);
            }
            if (in_array($role->name, PermissionCatalog::ROLES, true) || in_array(mb_strtolower($request->validated('name')), array_map('mb_strtolower', [...PermissionCatalog::ROLES, 'Platform Admin', 'platform-admin']), true)) {
                throw ValidationException::withMessages(['name' => 'Built-in and platform role names are reserved. Choose a custom company role name.']);
            }
            $this->foundation->delegableRoles($request->user(), $id ? [$id] : []);
            $permissions = $request->validated('permissions');
            if (collect($permissions)->diff($request->user()->getAllPermissions()->pluck('name'))->isNotEmpty()) {
                throw ValidationException::withMessages(['permissions' => 'You can only delegate permissions you hold.']);
            }
            $before = $id ? ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()] : [];
            $role->name = $request->validated('name');
            $role->save();
            $role->syncPermissions($permissions);
            $this->foundation->audit($request->user(), $id ? 'role.updated' : 'role.created', $role->name, ['before' => $before, 'after' => $request->validated()]);
        });

        return back()->with('success', 'Role saved.');
    }

    public function deleteRole(FoundationRequest $request, int $id): RedirectResponse
    {
        $this->foundation->change($request->user(), 'roles.manage', function () use ($request, $id) {
            $role = Role::where('company_id', $this->context->id())->findOrFail($id);
            Gate::authorize('manage', $role);
            $this->foundation->delegableRoles($request->user(), [$id]);
            if (in_array($role->name, PermissionCatalog::ROLES, true) || $role->users()->exists() || Invitation::where('company_id', $this->context->id())->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->get()->contains(fn ($invitation) => in_array($id, $invitation->role_ids))) {
                throw ValidationException::withMessages(['action' => 'Built-in, assigned or pending-invitation roles cannot be deleted.']);
            }
            $this->foundation->audit($request->user(), 'role.deleted', $role->name, ['permissions' => $role->permissions->pluck('name')->all()]);
            $role->delete();
        });

        return back()->with('success', 'Role deleted.');
    }

    public function invite(FoundationRequest $request): RedirectResponse
    {
        $this->foundation->change($request->user(), 'invitations.manage', fn () => $this->foundation->invite($request->user(), $request->validated()));

        return back()->with('success', 'Invitation queued for email delivery.');
    }

    public function revoke(FoundationRequest $request, int $id): RedirectResponse
    {
        $this->foundation->change($request->user(), 'invitations.manage', function () use ($request, $id) {
            $invitation = Invitation::where('company_id', $this->context->id())->findOrFail($id);
            Gate::authorize('manage', $invitation);
            if ($invitation->accepted_at || $invitation->revoked_at) {
                throw ValidationException::withMessages(['action' => 'This invitation has already been accepted or revoked.']);
            }
            $invitation->update(['revoked_at' => now()]);
            $this->foundation->audit($request->user(), 'invitation.revoked', $invitation->email);
        });

        return back()->with('success', 'Invitation revoked.');
    }

    public function showInvitation(Request $request, string $token): Response
    {
        $invitation = Invitation::where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 410, 'This invitation is no longer available.');
        abort_unless(mb_strtolower($request->user()->email) === $invitation->email, 403, 'Sign in with the invited email address.');

        return Inertia::render('workspace/invitation', ['companyName' => Company::findOrFail($invitation->company_id)->name, 'token' => $token, 'email' => $invitation->email]);
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $company = $this->foundation->accept($request->user(), $token);
        $request->session()->put('company_id', $company->id);
        $request->session()->forget('branch_id');

        return to_route('dashboard')->with('success', 'Invitation accepted. Welcome to the team.');
    }
}
