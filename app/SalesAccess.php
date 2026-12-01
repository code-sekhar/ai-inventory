<?php

namespace App;

use App\Models\Branch;
use App\Models\PosCart;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesAccess
{
    public function __construct(public CompanyContext $context, private FoundationService $foundation) {}

    public static function fail(string $message, string $field = 'action'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function sum(iterable $values, int $scale = 2): string
    {
        $value = InventoryDecimal::of('0');
        foreach ($values as $v) {
            $value = $value->plus((string) $v);
        }

        return $scale === 6 ? InventoryDecimal::quantity((string) $value) : ($scale === 8 ? InventoryDecimal::value((string) $value) : InventoryDecimal::money((string) $value));
    }

    public static function total(Builder $query, string $column): string
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateAggregate('sales_sum', fn ($context, $rowCount, $value) => (string) InventoryDecimal::of($context ?? '0')->plus((string) ($value ?? '0')), fn ($context, $rows) => $context ?? '0', 1);
            $value = $query->toBase()->selectRaw("sales_sum($column) as total")->value('total');
        } else {
            $value = $query->sum($column);
        }

        return InventoryDecimal::money((string) ($value ?? '0'));
    }

    public function allow(User $actor, string $permission, ?int $branchId = null, bool $active = false): void
    {
        $this->context->id();
        abort_unless($actor->can($permission), 403);
        if ($branchId !== null) {
            abort_unless($this->context->canAccessBranch($actor, $branchId), 403);
            if ($this->context->branch && $this->context->branch->id !== $branchId) {
                self::fail('Select this record branch, or all allowed branches, in the header.');
            }if ($active && ! Branch::where('company_id', $this->context->id())->whereKey($branchId)->where('is_active', true)->exists()) {
                self::fail('Activate this branch before posting.', 'branch_id');
            }
        }
    }

    public function change(User $actor, string $permission, Closure $action): mixed
    {
        return $this->foundation->change($actor, $permission, $action);
    }

    public function record(string $class, int $id): Model
    {
        return $class::where('company_id', $this->context->id())->findOrFail($id);
    }

    public function scope(Builder $query, User $actor, bool $branch = true): Builder
    {
        $query->where('company_id', $this->context->id());
        if ($branch) {
            $query->whereIn('branch_id', $this->context->branches($actor)->pluck('id'))->when($this->context->branch, fn ($q) => $q->where('branch_id', $this->context->branch->id));
        }

        return $query;
    }

    public function memo(string $class, User $actor, array $data, Closure $make): Model
    {
        $key = mb_strtolower($data['request_key']);
        $canonical = $data;
        unset($canonical['request_key']);
        $canonical['actor_id'] = $actor->id;
        $hash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
        $old = $class::where('company_id', $this->context->id())->where('request_key', $key)->first();
        if ($old) {
            if ($old->payload_hash !== $hash) {
                self::fail('This request key belongs to different input.', 'request_key');
            }if ($old->branch_id) {
                abort_unless($this->context->canAccessBranch($actor, $old->branch_id), 403);
                if ($this->context->branch && $this->context->branch->id !== $old->branch_id) {
                    self::fail('Select the record branch first.');
                }
            }

            return $old;
        }

        return $make(['company_id' => $this->context->id(), 'request_key' => $key, 'payload_hash' => $hash]);
    }

    public function cartOwner(User $actor, PosCart $cart): void
    {
        $this->allow($actor, 'pos.use', $cart->branch_id);
        abort_unless($cart->owner_id === $actor->id || $actor->can('pos.carts.manage'), 403);
    }

    public function actor(User $user): array
    {
        return ['actor_id' => $user->id, 'actor_name' => $user->name];
    }

    public function audit(User $actor, string $event, Model $record, ?string $reason = null): void
    {
        $this->foundation->audit($actor, 'sales.'.$event, class_basename($record).' #'.$record->id, ['record_id' => $record->id, 'branch_id' => $record->branch_id, 'actor_name' => $actor->name, 'reason' => $reason]);
    }
}
