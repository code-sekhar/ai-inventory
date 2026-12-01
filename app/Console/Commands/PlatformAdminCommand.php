<?php

namespace App\Console\Commands;

use App\Models\User;
use App\PlatformAdminAccess;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

class PlatformAdminCommand extends Command
{
    protected $signature = 'platform:admin {email? : Exact email of an existing account} {--revoke : Revoke platform-administrator access}';

    protected $description = 'Interactively grant or revoke platform access for an existing account, with confirmation and audit history';

    public function handle(PlatformAdminAccess $access): int
    {
        if (! $this->input->isInteractive() || $this->output->getVerbosity() <= OutputInterface::VERBOSITY_QUIET) {
            $this->error('This command requires interactive confirmation. Run it without --no-interaction.');

            return self::FAILURE;
        }
        if (! Schema::hasTable('platform_audit_logs') || ! Schema::hasTable('platform_admin_locks')) {
            $this->error('Platform storage is not installed. Run php artisan migrate before using this command.');

            return self::FAILURE;
        }
        $email = trim((string) ($this->argument('email') ?? $this->ask('Exact email of the existing account')));
        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Enter a valid, exact account email address.');

            return self::FAILURE;
        }
        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error('No account matches that exact email. No account was created or changed.');

            return self::FAILURE;
        }
        $grant = ! $this->option('revoke');
        $beforeAccess = (bool) $user->is_platform_admin;
        $this->table(['ID', 'Name', 'Email', 'Platform access'], [[$user->id, OutputFormatter::escape($user->name), OutputFormatter::escape($user->email), $beforeAccess ? 'Granted' : 'Not granted']]);
        if ($beforeAccess === $grant) {
            $this->info('The account already has the requested access state. Nothing changed.');

            return self::SUCCESS;
        }
        $operator = trim((string) $this->ask('Operator identity (recorded in audit history)'));
        $reason = trim((string) $this->ask('Reason for this access change'));
        if (Validator::make(['operator' => $operator, 'reason' => $reason], ['operator' => ['required', 'string', 'max:160'], 'reason' => ['required', 'string', 'max:500']])->fails()) {
            $this->error('Operator identity (up to 160 characters) and reason (up to 500 characters) are required. Nothing changed.');

            return self::FAILURE;
        }
        $action = $grant ? 'Grant' : 'Revoke';
        if (! $this->confirm($action.' platform-admin access for '.$user->email.' (account #'.$user->id.')?', false)) {
            $this->info('Cancelled. Nothing changed.');

            return self::SUCCESS;
        }
        try {
            $access->change($user->id, $user->email, $beforeAccess, $grant, $operator, $reason);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info($grant ? 'Platform access granted and audited. Sign in normally, then open /platform.' : 'Platform access revoked and audited.');

        return self::SUCCESS;
    }
}
