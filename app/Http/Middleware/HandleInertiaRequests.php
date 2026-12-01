<?php

namespace App\Http\Middleware;

use App\CompanyContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'workspace' => fn () => $this->workspace($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'auth' => [
                'user' => $request->user(),
                'can_access_platform' => fn () => $request->user()?->hasPlatformAccess() ?? false,
            ],
        ]);
    }

    private function workspace(Request $request): array
    {
        $context = app(CompanyContext::class);
        $user = $request->user();

        return [
            'company' => $context->company,
            'branch' => $context->branch,
            'companies' => $user ? $user->companies()->orderBy('name')->get(['companies.id', 'companies.name']) : [],
            'branches' => $user && $context->company ? $context->branches($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'permissions' => $user && $context->company ? $user->getAllPermissions()->pluck('name')->values() : [],
            'roles' => $user && $context->company ? $user->getRoleNames() : [],
        ];
    }
}
