<?php

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\PlatformAdminAccess;
use Illuminate\Testing\PendingCommand;

function confirmedPlatformCommand(User $user, bool $revoke = false, string $confirmation = 'yes'): PendingCommand
{
    return test()->artisan('platform:admin', ['email' => $user->email, '--revoke' => $revoke])
        ->expectsTable(['ID', 'Name', 'Email', 'Platform access'], [[$user->id, $user->name, $user->email, $user->is_platform_admin ? 'Granted' : 'Not granted']])
        ->expectsQuestion('Operator identity (recorded in audit history)', 'Test operator')
        ->expectsQuestion('Reason for this access change', 'Operator approved bootstrap')
        ->expectsConfirmation(($revoke ? 'Revoke' : 'Grant').' platform-admin access for '.$user->email.' (account #'.$user->id.')?', $confirmation);
}

test('confirmed CLI grant changes only the matched account and records an audit', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    confirmedPlatformCommand($user)->assertSuccessful();

    expect($user->fresh()->hasPlatformAccess())->toBeTrue();
    expect($other->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('memberships', 0);
    $this->assertDatabaseHas('platform_audit_logs', [
        'target_user_id' => $user->id, 'target_email' => $user->email, 'event' => 'platform_admin.granted',
        'operator' => 'Test operator', 'reason' => 'Operator approved bootstrap', 'source' => 'artisan', 'before_access' => false, 'after_access' => true,
    ]);
});

test('a confirmed revoke preserves other administrators and records the change', function () {
    $target = User::factory()->platformAdmin()->create();
    $remaining = User::factory()->platformAdmin()->create();
    confirmedPlatformCommand($target, true)->assertSuccessful();

    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    expect($remaining->fresh()->hasPlatformAccess())->toBeTrue();
    $this->assertDatabaseHas('platform_audit_logs', ['target_user_id' => $target->id, 'event' => 'platform_admin.revoked', 'before_access' => true, 'after_access' => false]);
});

test('the final administrator cannot be revoked even after confirmation', function () {
    $target = User::factory()->platformAdmin()->create();
    confirmedPlatformCommand($target, true)->expectsOutputToContain('The final platform administrator cannot be revoked')->assertFailed();
    expect($target->fresh()->hasPlatformAccess())->toBeTrue();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('cancelled changes leave access and audit history unchanged', function () {
    $target = User::factory()->create();
    confirmedPlatformCommand($target, false, 'no')->expectsOutputToContain('Cancelled')->assertSuccessful();
    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('CLI requires an exact email and never creates missing accounts', function (string $email) {
    User::factory()->create(['email' => 'operator@example.com']);
    $this->artisan('platform:admin', ['email' => $email])->expectsOutputToContain('No account matches that exact email')->assertFailed();
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('platform_audit_logs', 0);
})->with(['other@example.com', 'Operator@example.com']);

test('CLI rejects invalid email syntax before looking up an account', function () {
    $this->artisan('platform:admin', ['email' => 'not-an-email'])->expectsOutputToContain('Enter a valid, exact account email address')->assertFailed();
    $this->assertDatabaseCount('users', 0);
});

test('CLI refuses non-interactive changes', function () {
    $target = User::factory()->create();
    $this->artisan('platform:admin', ['email' => $target->email, '--no-interaction' => true])->assertFailed();
    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('a repeated grant does not generate a false access-change audit', function () {
    $target = User::factory()->platformAdmin()->create();
    $this->artisan('platform:admin', ['email' => $target->email])->expectsOutputToContain('Nothing changed')->assertSuccessful();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('operator identity and reason cannot be left blank', function () {
    $target = User::factory()->create();
    $this->artisan('platform:admin', ['email' => $target->email])
        ->expectsQuestion('Operator identity (recorded in audit history)', '   ')
        ->expectsQuestion('Reason for this access change', '')
        ->expectsOutputToContain('are required')->assertFailed();
    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('an account changed while awaiting confirmation must be reviewed again', function () {
    $target = User::factory()->create();
    $email = $target->email;
    $target->update(['email' => 'changed@example.com']);

    expect(fn () => app(PlatformAdminAccess::class)->change($target->id, $email, false, true, 'Test operator', 'Bootstrap'))
        ->toThrow(DomainException::class, 'The account changed while awaiting confirmation');
    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('failed audit persistence rolls back the privilege change', function () {
    $target = User::factory()->create();
    PlatformAuditLog::creating(function (): void {
        throw new RuntimeException('Audit storage failure');
    });
    try {
        expect(fn () => app(PlatformAdminAccess::class)->change($target->id, $target->email, false, true, 'Test operator', 'Bootstrap'))->toThrow(RuntimeException::class);
        expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    } finally {
        PlatformAuditLog::flushEventListeners();
    }
});

test('quiet mode cannot hide the account preview during a privilege change', function () {
    $target = User::factory()->create();
    $this->artisan('platform:admin', ['email' => $target->email, '--quiet' => true])->assertFailed();
    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
    $this->assertDatabaseCount('platform_audit_logs', 0);
});

test('omitting the email prompts for an exact account before showing confirmation', function () {
    $target = User::factory()->create();
    $this->artisan('platform:admin')
        ->expectsQuestion('Exact email of the existing account', $target->email)
        ->expectsTable(['ID', 'Name', 'Email', 'Platform access'], [[$target->id, $target->name, $target->email, 'Not granted']])
        ->expectsQuestion('Operator identity (recorded in audit history)', 'Setup operator')
        ->expectsQuestion('Reason for this access change', 'Cancelled bootstrap')
        ->expectsConfirmation('Grant platform-admin access for '.$target->email.' (account #'.$target->id.')?', 'no')
        ->assertSuccessful();
    expect($target->fresh()->hasPlatformAccess())->toBeFalse();
});
