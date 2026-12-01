<?php

namespace App;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class PlatformAdminAccess
{
    public function change(int $userId, string $email, bool $expectedAccess, bool $grant, string $operator, string $reason): bool
    {
        return DB::transaction(function () use ($userId, $email, $expectedAccess, $grant, $operator, $reason) {
            /** This shared write lock serializes grants and revocations on PostgreSQL and SQLite. */
            if (DB::table('platform_admin_locks')->where('id', 1)->update(['id' => 1]) !== 1) {
                throw new DomainException('The platform administration lock is missing. Check the platform migration.');
            }
            $user = User::whereKey($userId)->lockForUpdate()->first();
            if (! $user || $user->email !== $email || (bool) $user->is_platform_admin !== $expectedAccess) {
                throw new DomainException('The account changed while awaiting confirmation. Run the command again.');
            }
            if ((bool) $user->is_platform_admin === $grant) {
                return false;
            }
            if (! $grant && User::where('is_platform_admin', true)->count() <= 1) {
                throw new DomainException('The final platform administrator cannot be revoked. Grant another existing account first.');
            }
            $user->forceFill(['is_platform_admin' => $grant])->save();
            PlatformAuditLog::create([
                'target_user_id' => $user->id, 'target_name' => $user->name, 'target_email' => $user->email,
                'event' => $grant ? 'platform_admin.granted' : 'platform_admin.revoked',
                'operator' => $operator, 'reason' => $reason, 'source' => 'artisan',
                'before_access' => $expectedAccess, 'after_access' => $grant,
            ]);

            return true;
        }, 3);
    }
}
