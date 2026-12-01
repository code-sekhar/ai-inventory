<?php

namespace App\Http\Requests;

use App\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FoundationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->permission();

        return $this->user() && ($permission === null || (app(CompanyContext::class)->company && $this->user()->can($permission)));
    }

    public function permission(): ?string
    {
        return match (true) {
            $this->routeIs('company.update') => 'company.manage',
            $this->routeIs('branches.*') => 'branches.manage',
            $this->routeIs('locations.*') => 'locations.manage',
            $this->routeIs('members.*') => 'members.manage',
            $this->routeIs('roles.*') => 'roles.manage',
            $this->routeIs('invitations.store', 'invitations.revoke') => 'invitations.manage',
            default => null,
        };
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
        if ($this->has('code')) {
            $this->merge(['code' => mb_strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->company?->id;
        $name = ['required', 'string', 'max:160'];
        $branchIds = ['present', 'array'];
        $access = [
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['required', 'integer', 'distinct', Rule::exists('roles', 'id')->where('company_id', $companyId)],
            'branch_ids' => $branchIds,
            'branch_ids.*' => ['required', 'integer', 'distinct', Rule::exists('branches', 'id')->where('company_id', $companyId)],
        ];
        if ($this->isMethod('delete')) {
            return [];
        }

        return match (true) {
            $this->routeIs('company.store', 'company.update') => [
                'name' => $name, 'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:500'],
                'currency' => ['required', Rule::in(['INR', 'USD', 'EUR', 'GBP', 'AED'])],
                'timezone' => ['required', 'timezone'],
            ],
            $this->routeIs('context.switch') => [
                'company_id' => ['required', 'integer', Rule::exists('memberships', 'company_id')->where('user_id', $this->user()->id)],
                'branch_id' => ['nullable', 'integer'],
            ],
            $this->routeIs('branches.store', 'branches.update') => [
                'name' => $name,
                'code' => ['required', 'string', 'max:24', 'alpha_dash', Rule::unique('branches')->where('company_id', $companyId)->ignore($this->route('id'))],
                'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:500'],
                'is_active' => ['required', 'boolean'],
            ],
            $this->routeIs('locations.store', 'locations.update') => [
                'name' => $name,
                'code' => ['required', 'string', 'max:24', 'alpha_dash', Rule::unique('stock_locations')->where('company_id', $companyId)->ignore($this->route('id'))],
                'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
                'is_active' => ['required', 'boolean'],
            ],
            $this->routeIs('members.update') => $access,
            $this->routeIs('invitations.store') => [...$access, 'email' => ['required', 'email', 'max:255']],
            $this->routeIs('roles.store', 'roles.update') => [
                'name' => [...$name, Rule::unique('roles')->where('company_id', $companyId)->ignore($this->route('id'))],
                'permissions' => ['present', 'array'],
                'permissions.*' => ['required', 'string', 'distinct', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
            ],
            default => [],
        };
    }
}
