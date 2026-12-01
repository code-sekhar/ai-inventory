<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlatformIndexRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Membership;
use App\Models\PlatformAuditLog;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class PlatformController extends Controller
{
    public function dashboard(): Response
    {
        return Inertia::render('platform/dashboard', [
            'stats' => [
                'companies' => Company::count(), 'users' => User::count(),
                'memberships' => Membership::count(), 'branches' => Branch::count(),
                'locations' => StockLocation::count(), 'platformAdmins' => User::where('is_platform_admin', true)->count(),
            ],
            'recentAudit' => PlatformAuditLog::latest('id')->limit(5)->get(),
        ]);
    }

    public function companies(PlatformIndexRequest $request): Response
    {
        $search = $request->validated('search') ?? '';
        $sort = $request->validated('sort') ?? 'newest';
        $companies = $this->companyQuery()
            ->when($search !== '', fn (Builder $query) => $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($search).'%']))
            ->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString()
            ->through(fn (Company $company): array => $this->companySummary($company));

        return Inertia::render('platform/index', [
            'section' => 'companies', 'records' => $companies, 'filters' => ['search' => $search, 'sort' => $sort],
        ]);
    }

    public function company(int $id): Response
    {
        $company = $this->companyQuery()->findOrFail($id);

        return Inertia::render('platform/company', [
            'company' => $this->companySummary($company),
            'branches' => $company->branches()->orderBy('id')->paginate(15, ['id', 'name', 'code', 'is_active']),
        ]);
    }

    public function users(PlatformIndexRequest $request): Response
    {
        $search = $request->validated('search') ?? '';
        $sort = $request->validated('sort') ?? 'newest';
        $users = User::select(['id', 'name', 'email', 'email_verified_at', 'is_platform_admin', 'created_at'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $term = '%'.mb_strtolower($search).'%';
                $query->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(email) LIKE ?', [$term]);
            }))
            ->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'email_verified' => $user->email_verified_at !== null,
                'platform_admin' => (bool) $user->is_platform_admin, 'created_at' => $user->created_at,
            ]);

        return Inertia::render('platform/index', [
            'section' => 'users', 'records' => $users, 'filters' => ['search' => $search, 'sort' => $sort],
        ]);
    }

    public function audit(PlatformIndexRequest $request): Response
    {
        $search = $request->validated('search') ?? '';
        $sort = $request->validated('sort') ?? 'newest';
        $audit = PlatformAuditLog::query()
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $term = '%'.mb_strtolower($search).'%';
                $query->whereRaw('LOWER(target_email) LIKE ?', [$term])->orWhereRaw('LOWER(operator) LIKE ?', [$term])->orWhereRaw('LOWER(event) LIKE ?', [$term]);
            }))
            ->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString();

        return Inertia::render('platform/index', [
            'section' => 'audit', 'records' => $audit, 'filters' => ['search' => $search, 'sort' => $sort],
        ]);
    }

    private function companyQuery(): Builder
    {
        return Company::select(['id', 'name', 'currency', 'timezone', 'created_at'])
            ->withCount(['branches', 'memberships', 'branches as active_branches_count' => fn (Builder $query) => $query->where('is_active', true)]);
    }

    /** @return array{id: int, name: string, currency: string, timezone: string, created_at: mixed, branches_count: int, active_branches_count: int, memberships_count: int, foundation_status: string} */
    private function companySummary(Company $company): array
    {
        return [
            'id' => $company->id, 'name' => $company->name, 'currency' => $company->currency,
            'timezone' => $company->timezone, 'created_at' => $company->created_at,
            'branches_count' => $company->branches_count, 'active_branches_count' => $company->active_branches_count,
            'memberships_count' => $company->memberships_count,
            'foundation_status' => $company->active_branches_count > 0 && $company->memberships_count > 0 ? 'Foundation ready' : 'Setup incomplete',
        ];
    }
}
