<?php

namespace App;

use App\Models\CashEntry;
use App\Models\CashRegister;
use App\Models\Membership;
use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Support\Str;

class RegisterService
{
    public function __construct(private SalesAccess $access) {}

    public function save(User $actor, array $data, ?int $id): CashRegister
    {
        return $this->access->change($actor, 'registers.manage', function () use ($actor, $data, $id) {
            $this->access->allow($actor, 'registers.manage', (int) $data['branch_id']);
            $record = $id ? $this->access->record(CashRegister::class, $id) : new CashRegister(['company_id' => $this->access->context->id()]);
            if ($id) {
                $this->access->allow($actor, 'registers.manage', $record->branch_id);
                if ($record->branch_id !== (int) $data['branch_id'] && RegisterSession::where('register_id', $id)->exists()) {
                    SalesAccess::fail('A register with history cannot change branch.', 'branch_id');
                }
            }if (CashRegister::where('company_id', $this->access->context->id())->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                SalesAccess::fail('Register code already used.', 'code');
            }$record->fill($data)->save();
            $this->access->audit($actor, 'register.saved', $record);

            return $record;
        });
    }

    public function open(User $actor, array $data): RegisterSession
    {
        return $this->access->change($actor, 'registers.open', function () use ($actor, $data) {
            $register = $this->access->record(CashRegister::class, (int) $data['register_id']);
            $this->access->allow($actor, 'registers.use', $register->branch_id, true);

            return $this->access->memo(RegisterSession::class, $actor, $data, function ($identity) use ($actor, $data, $register) {
                if (! $register->is_active) {
                    SalesAccess::fail('Activate this register first.');
                }if (RegisterSession::where('register_id', $register->id)->where('state', 'open')->exists()) {
                    SalesAccess::fail('This register already has an open session.');
                }$cashierId = (int) ($data['cashier_id'] ?? $actor->id);
                if ($cashierId !== $actor->id) {
                    $this->access->allow($actor, 'registers.manage', $register->branch_id);
                }$membership = Membership::where('company_id', $register->company_id)->where('user_id', $cashierId)->firstOrFail();
                $cashier = User::findOrFail($cashierId);
                abort_unless($cashier->can('registers.use') && ($cashier->hasRole('Owner') || $membership->branches()->whereKey($register->branch_id)->exists()), 403);
                $session = RegisterSession::create([...$identity, 'branch_id' => $register->branch_id, 'register_id' => $register->id, 'cashier_id' => $cashierId, 'cashier_name' => $cashier->name, 'currency' => $this->access->context->company->currency, 'state' => 'open', 'opening_float' => InventoryDecimal::money($data['opening_float']), 'expected_cash' => InventoryDecimal::money($data['opening_float']), 'opened_at' => now(), ...$this->access->actor($actor)]);
                $this->access->audit($actor, 'register.opened', $session);

                return $session;
            });
        });
    }

    public function session(User $actor, int $id, int $branchId): RegisterSession
    {
        $session = $this->access->record(RegisterSession::class, $id);
        $this->access->allow($actor, 'registers.use', $branchId, true);
        abort_unless($session->branch_id === $branchId && ($session->cashier_id === $actor->id || $actor->can('registers.manage')), 403);
        if ($session->state !== 'open') {
            SalesAccess::fail('The register session is closed. Open/select a current session.', 'session_id');
        }

        return $session;
    }

    public function entry(User $actor, RegisterSession $session, string $kind, string $amount, string $reason, ?int $collectionId = null, ?int $refundId = null, ?array $identity = null): CashEntry
    {
        $session = $this->session($actor, $session->id, $session->branch_id);
        $expected = InventoryDecimal::money((string) InventoryDecimal::of((string) $session->expected_cash)->plus($amount));
        if (InventoryDecimal::of($expected)->isNegative()) {
            SalesAccess::fail('Cash outflow exceeds expected register cash.');
        }$entry = CashEntry::create([...($identity ?? ['company_id' => $session->company_id, 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', Str::uuid()->toString())]), 'branch_id' => $session->branch_id, 'session_id' => $session->id, 'collection_id' => $collectionId, 'refund_id' => $refundId, 'kind' => $kind, 'amount' => InventoryDecimal::money($amount), 'reason' => $reason, ...$this->access->actor($actor)]);
        $session->update(['expected_cash' => $expected]);

        return $entry;
    }

    public function cash(User $actor, int $id, array $data): CashEntry
    {
        return $this->access->change($actor, 'registers.cash', function () use ($actor, $id, $data) {
            $session = $this->access->record(RegisterSession::class, $id);

            return $this->access->memo(CashEntry::class, $actor, ['session_id' => $id, ...$data], function ($identity) use ($actor, $session, $data) {
                if (! InventoryDecimal::of($data['amount'])->isPositive()) {
                    SalesAccess::fail('Cash entry amount must be positive.', 'amount');
                }$amount = $data['kind'] === 'out' ? (string) InventoryDecimal::of($data['amount'])->negated() : $data['amount'];
                $entry = $this->entry($actor, $session, $data['kind'], $amount, $data['reason'], identity: $identity);
                $this->access->audit($actor, 'register.cash', $entry, $data['reason']);

                return $entry;
            });
        });
    }

    public function close(User $actor, int $id, array $data): RegisterSession
    {
        return $this->access->change($actor, 'registers.close', function () use ($actor, $id, $data) {
            $session = $this->session($actor, $id, $this->access->record(RegisterSession::class, $id)->branch_id);
            $variance = InventoryDecimal::money((string) InventoryDecimal::of($data['closing_count'])->minus((string) $session->expected_cash));
            if (! InventoryDecimal::of($variance)->isZero() && trim($data['reason'] ?? '') === '') {
                SalesAccess::fail('Explain the cash variance.', 'reason');
            }$session->update(['state' => 'closed', 'closing_count' => InventoryDecimal::money($data['closing_count']), 'variance' => $variance, 'closed_at' => now(), 'closed_by' => $actor->name, 'close_reason' => $data['reason'] ?? null]);
            $this->access->audit($actor, 'register.closed', $session, $data['reason'] ?? null);

            return $session;
        });
    }
}
