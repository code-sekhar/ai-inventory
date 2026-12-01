<?php

namespace App\Http\Middleware;

use App\CompanyContext;
use App\Models\Membership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCompanyContext
{
    public function __construct(private CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        setPermissionsTeamId(null);
        $this->context->company = null;
        $this->context->membership = null;
        $this->context->branch = null;
        if ($user = $request->user()) {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $membership = Membership::with('company')->where('user_id', $user->id)
                ->where('company_id', $request->session()->get('company_id'))->first();
            if ($membership) {
                $this->context->membership = $membership;
                $this->context->company = $membership->company;
                setPermissionsTeamId($membership->company_id);
                $this->context->branch = $this->context->branches($user)->where('is_active', true)
                    ->whereKey($request->session()->get('branch_id'))->first();
                if (! $this->context->branch) {
                    $request->session()->forget('branch_id');
                }
            } else {
                $request->session()->forget(['company_id', 'branch_id']);
            }
        }
        try {
            return $next($request);
        } finally {
            setPermissionsTeamId(null);
            $request->user()?->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
