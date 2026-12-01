<?php

namespace App;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\StockLocation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class FoundationService
{
    public function __construct(private CompanyContext $context, private PermissionCatalog $catalog) {}

    public function createCompany(User $user, array $data): Company
    {
        return DB::transaction(function () use ($user, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $company = Company::create($data);
            $this->catalog->seedCompany($company);
            Membership::create(['company_id' => $company->id, 'user_id' => $user->id]);
            $branch = Branch::create(['company_id' => $company->id, 'name' => 'Main branch', 'code' => 'MAIN', 'is_active' => true]);
            StockLocation::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Main stock', 'code' => 'MAIN', 'is_active' => true]);
            $previousTeam = getPermissionsTeamId();
            try {
                setPermissionsTeamId($company->id);
                $user->unsetRelation('roles')->unsetRelation('permissions');
                $user->assignRole(Role::where('company_id', $company->id)->where('name', 'Owner')->firstOrFail());
            } finally {
                setPermissionsTeamId($previousTeam);
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }
            AuditLog::create(['company_id' => $company->id, 'actor_id' => $user->id, 'event' => 'company.created', 'subject' => $company->name, 'changes' => $data]);

            return $company;
        });
    }

    public function change(User $actor, string $permission, Closure $callback): mixed
    {
        return DB::transaction(function () use ($actor, $permission, $callback) {
            // Acquiring a write lock first also serializes foundation changes on SQLite.
            Company::whereKey($this->context->id())->update(['updated_at' => now()]);
            abort_unless(Membership::where('company_id', $this->context->id())->where('user_id', $actor->id)->exists(), 403);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
            abort_unless($actor->can($permission), 403);

            return $callback();
        }, 3);
    }

    public function audit(User $actor, string $event, string $subject, array $changes = []): void
    {
        AuditLog::create(['company_id' => $this->context->id(), 'actor_id' => $actor->id, 'event' => $event, 'subject' => $subject, 'changes' => $changes]);
    }

    public function delegableRoles(User $actor, array $ids): Collection
    {
        $roles = Role::with('permissions')->where('company_id', $this->context->id())->whereIn('id', $ids)->get();
        if ($roles->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['role_ids' => 'Choose roles from the active company.']);
        }
        foreach ($roles as $role) {
            if (($role->name === 'Owner' && ! $actor->hasRole('Owner')) || $role->permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty()) {
                throw ValidationException::withMessages(['role_ids' => 'You cannot delegate this role. Its authority exceeds your own.']);
            }
        }

        return $roles;
    }

    public function validateBranches(User $actor, array $ids): void
    {
        $allowed = $this->context->branches($actor)->whereIn('id', $ids)->count();
        if ($allowed !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['branch_ids' => 'You can only grant branches you can access.']);
        }
    }

    public function canManageMember(User $actor, Membership $member, Collection $allowedBranchIds): bool
    {
        $roles = $member->user->roles;
        $permissions = $actor->getAllPermissions()->pluck('name');

        return $actor->can('members.manage')
            && ($actor->hasRole('Owner') || ! $roles->contains('name', 'Owner'))
            && $roles->flatMap(fn (Role $role) => $role->permissions->pluck('name'))->diff($permissions)->isEmpty()
            && $member->branches->pluck('id')->diff($allowedBranchIds)->isEmpty();
    }

    public function changeMember(User $actor, Membership $member, ?array $data): void
    {
        $target = $member->user;
        $target->unsetRelation('roles')->unsetRelation('permissions');
        $this->delegableRoles($actor, $target->roles->pluck('id')->all());
        $this->validateBranches($actor, $member->branches()->pluck('branches.id')->all());
        $roles = $data ? $this->delegableRoles($actor, $data['role_ids']) : collect();
        $this->validateBranches($actor, $data['branch_ids'] ?? []);
        if ($target->hasRole('Owner') && ! $roles->contains('name', 'Owner')) {
            $ownerRole = Role::where('company_id', $this->context->id())->where('name', 'Owner')->firstOrFail();
            $owners = DB::table('model_has_roles')->where('model_type', User::class)->where('company_id', $this->context->id())->where('role_id', $ownerRole->id)->count();
            if ($owners <= 1) {
                throw ValidationException::withMessages(['role_ids' => 'The last company Owner cannot be removed or demoted.']);
            }
        }
        $before = ['role_ids' => $target->roles->pluck('id')->all(), 'branch_ids' => $member->branches()->pluck('branches.id')->all()];
        $target->syncRoles($roles);
        if ($data) {
            $member->branches()->syncWithPivotValues($data['branch_ids'], ['company_id' => $member->company_id]);
        } else {
            DB::table('model_has_permissions')->where('company_id', $member->company_id)->where('model_type', User::class)->where('model_id', $target->id)->delete();
            $member->delete();
        }
        $this->audit($actor, $data ? 'member.updated' : 'member.removed', $target->email, ['before' => $before, 'after' => $data]);
    }

    public function invite(User $actor, array $data): void
    {
        $this->delegableRoles($actor, $data['role_ids']);
        $this->validateBranches($actor, $data['branch_ids']);
        if (Membership::where('company_id', $this->context->id())->whereHas('user', fn ($query) => $query->where('email', $data['email']))->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already a member.']);
        }
        if (! CompanyInvitationNotification::hasSafeMailTransport()) {
            throw ValidationException::withMessages(['email' => 'Configure SMTP or another private mail transport before sending invitations. Invitation links must not be written to logs.']);
        }
        $token = Str::random(64);
        $invitation = Invitation::updateOrCreate(['company_id' => $this->context->id(), 'email' => $data['email']], [
            'invited_by' => $actor->id, 'token_hash' => hash('sha256', $token), 'role_ids' => $data['role_ids'], 'branch_ids' => $data['branch_ids'],
            'expires_at' => now()->addDays(7), 'accepted_at' => null, 'revoked_at' => null,
        ]);
        Notification::route('mail', $data['email'])->notify(new CompanyInvitationNotification($this->context->company->name, $token));
        $this->audit($actor, 'invitation.sent', $data['email'], ['invitation_id' => $invitation->id, 'role_ids' => $data['role_ids'], 'branch_ids' => $data['branch_ids']]);
    }

    public function accept(User $user, string $token): Company
    {
        return DB::transaction(function () use ($user, $token) {
            $invitation = Invitation::where('token_hash', hash('sha256', $token))->firstOrFail();
            Company::whereKey($invitation->company_id)->update(['updated_at' => now()]);
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $invitation->refresh();
            abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 410, 'This invitation is no longer available.');
            abort_unless(mb_strtolower($user->email) === $invitation->email, 403, 'Sign in with the invited email address.');
            $company = Company::findOrFail($invitation->company_id);
            $previous = getPermissionsTeamId();
            $oldCompany = $this->context->company;
            $oldMembership = $this->context->membership;
            try {
                setPermissionsTeamId($company->id);
                $this->context->company = $company;
                $inviterMembership = Membership::where('company_id', $company->id)->where('user_id', $invitation->invited_by)->first();
                abort_unless($inviterMembership, 410, 'The inviter is no longer a member.');
                $this->context->membership = $inviterMembership;
                $inviter = $inviterMembership->user;
                abort_unless($inviter->can('invitations.manage'), 410, 'The inviter can no longer invite members.');
                $roles = $this->delegableRoles($inviter, $invitation->role_ids);
                $this->validateBranches($inviter, $invitation->branch_ids);
                if (Membership::where('company_id', $company->id)->where('user_id', $user->id)->exists()) {
                    throw ValidationException::withMessages(['action' => 'You are already a member of this company.']);
                }
                $membership = Membership::create(['company_id' => $company->id, 'user_id' => $user->id]);
                $membership->branches()->syncWithPivotValues($invitation->branch_ids, ['company_id' => $company->id]);
                $user->unsetRelation('roles')->unsetRelation('permissions')->syncRoles($roles);
                $invitation->update(['accepted_at' => now()]);
                if (! $user->email_verified_at) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
                $this->audit($user, 'invitation.accepted', $user->email, ['invitation_id' => $invitation->id]);
            } finally {
                setPermissionsTeamId($previous);
                $this->context->company = $oldCompany;
                $this->context->membership = $oldMembership;
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }

            return $company;
        }, 3);
    }
}
