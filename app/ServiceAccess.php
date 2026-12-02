<?php

namespace App;

use App\Models\ServiceApproval;
use App\Models\ServiceEstimate;
use App\Models\ServiceEvent;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class ServiceAccess
{
    public function __construct(public SalesAccess $access) {}

    public function job(User $actor, int $id, string $permission = 'service.jobs.view', bool $active = false): ServiceJob
    {
        $job = $this->access->record(ServiceJob::class, $id);
        $this->access->allow($actor, $permission, $job->branch_id, $active);
        abort_unless($actor->can('service.jobs.view_all') || $job->technician_id === $actor->id, 403);

        return $job;
    }

    public function mutable(ServiceJob $job): void
    {
        if (in_array($job->status, ['Delivered', 'Cancelled'], true)) {
            SalesAccess::fail('Terminal jobs are read-only. Create an authorized linked rework job.');
        }
    }

    public function change(User $actor, int $id, string $permission, string $action, array $data, \Closure $apply): ServiceJob
    {
        return $this->access->change($actor, $permission, function () use ($actor, $id, $permission, $action, $data, $apply) {
            $job = $this->job($actor, $id, $permission, true);
            $job = ServiceJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            $key = mb_strtolower($data['request_key']);
            $canonical = function ($value) use (&$canonical) {
                if ($value instanceof UploadedFile) {
                    return ['mime' => $value->getMimeType(), 'hash' => hash_file('sha256', $value->getRealPath())];
                }

return is_array($value) ? array_map($canonical, $value) : $value;
            };
            $hash = hash('sha256', json_encode([$id, $action, $canonical($data), $actor->id], JSON_THROW_ON_ERROR));
            $old = ServiceEvent::where('company_id', $job->company_id)->where('request_key', $key)->first();
            if ($old) {
                if ($old->payload_hash !== $hash) {
                    SalesAccess::fail('Request key belongs to different service input.', 'request_key');
                }

return $job;
            }if ($job->version !== (int) $data['version']) {
                SalesAccess::fail('This job changed. Reload before applying this action.', 'version');
            }$before = $job->only(['status', 'technician_id', 'technician_name', 'estimate_id']);
            $apply($job);
            $job->increment('version');
            $this->event($actor, $job, $action, $data['reason'] ?? $action, ['before' => $before, 'after' => $job->only(['status', 'technician_id', 'technician_name', 'estimate_id']), 'input' => collect($data)->only(['product_id', 'reservation_id', 'consumption_id', 'deposit_id', 'estimate_id', 'quantity', 'technician_id', 'visibility'])->all(), 'status' => $job->status, 'version' => $job->version], $key, $hash, $data['visibility'] ?? 'internal');

            return $job->fresh();
        });
    }

    public function event(User $actor, ServiceJob $job, string $action, string $reason, array $data = [], ?string $key = null, ?string $hash = null, string $visibility = 'internal'): void
    {
        ServiceEvent::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'job_id' => $job->id, 'request_key' => $key ?? Str::uuid()->toString(), 'payload_hash' => $hash ?? hash('sha256', Str::uuid()->toString()), 'action' => $action, 'reason' => $reason, 'visibility' => $visibility, 'data' => $data, ...$this->access->actor($actor)]);
        $this->access->audit($actor, 'service.'.$action, $job, $action === 'note' ? 'Note recorded' : $reason);
    }

    public function approved(ServiceJob $job): ServiceEstimate
    {
        $estimate = ServiceEstimate::where('company_id', $job->company_id)->where('job_id', $job->id)->find($job->estimate_id);
        if (! $estimate || ! ServiceApproval::where('estimate_id', $estimate->id)->where('approved',true)->exists()) {
            SalesAccess::fail('The current estimate needs recorded customer approval.');
        }

return $estimate;
    }

    public function financial(User $actor): bool
    {
        return $actor->can('service.finance.view');
    }
}
