<?php

namespace App;

use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\ServiceApproval;
use App\Models\ServiceConsumption;
use App\Models\ServiceDeposit;
use App\Models\ServiceEstimate;
use App\Models\ServiceEvent;
use App\Models\ServiceJob;
use App\Models\ServicePhoto;
use App\Models\ServiceReservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ServiceRead
{
    public function __construct(private ServiceAccess $scope, private InventoryRead $inventory) {}

    public function query(User $actor): Builder
    {
        $this->scope->access->allow($actor, 'service.jobs.view');
        $q = $this->scope->access->scope(ServiceJob::query(), $actor);
        if (! $actor->can('service.jobs.view_all')) {
            $q->where('technician_id', $actor->id);
        }

        return $q;
    }

    public function row(ServiceJob $job, User $actor): array
    {
        return [...$job->only(['id', 'reference', 'branch_id', 'location_id', 'customer_id', 'device_id', 'parent_id', 'version', 'status', 'technician_id', 'technician_name', 'complaint', 'condition', 'accessories', 'customer_supplied_parts', 'acknowledgement', 'qc', 'warranty_days', 'warranty_terms', 'delivered_at', 'actor_name', 'created_at']), 'delivery' => $job->delivery === null ? null : ($this->scope->financial($actor) ? $job->delivery : collect($job->delivery)->except('credit_reason')->all()), 'customer' => $job->intake_snapshot['customer']['name'], 'device' => implode(' ', array_filter($job->intake_snapshot['device'])), 'expected_date' => $job->expected_date?->toDateString(), 'warranty_start' => $job->warranty_start?->toDateString(), ...$this->scope->financial($actor) ? $job->only(['invoice_id']) : []];
    }

    public function index(Request $request): array
    {
        $u = $request->user();
        $q = $this->query($u);
        $filters = ['search' => is_string($request->search) ? mb_substr($request->search, 0, 160) : '', 'status' => is_string($request->status) ? $request->status : '', 'technician_id' => is_scalar($request->technician_id) ? (string) $request->technician_id : '', 'overdue' => $request->boolean('overdue')];
        if ($filters['search']) {
            $q->where(fn ($q) => $q->whereLike('reference', '%'.$filters['search'].'%')->orWhereLike('complaint', '%'.$filters['search'].'%'));
        }$q->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))->when($filters['technician_id'], fn ($q) => $q->where('technician_id', (int) $filters['technician_id']));
        if ($filters['overdue']) {
            $q->whereNotIn('status', ['Delivered', 'Cancelled'])->whereDate('expected_date', '<', now($this->scope->access->context->company->timezone)->toDateString());
        }

        return ['records' => $q->latest('id')->paginate(20)->withQueryString()->through(fn ($j) => $this->row($j, $u)), 'filters' => $filters, 'technicians' => $this->technicians($u)];
    }

    public function technicians(User $u): array
    {
        if (! $u->can('service.assign')) {
            return [];
        }$company = $this->scope->access->context->id();

        return User::whereIn('id', Membership::where('company_id', $company)->select('user_id'))->orderBy('name')->limit(100)->get(['id', 'name'])->filter(fn ($user) => $user->can('service.diagnose'))->values()->toArray();
    }

    public function options(User $actor): array
    {
        return ['sessions' => $actor->can('registers.use') ? $this->scope->access->scope(RegisterSession::query(), $actor)->where('state', 'open')->when(! $actor->can('registers.manage'), fn ($q) => $q->where('cashier_id', $actor->id))->limit(100)->get(['id', 'branch_id', 'cashier_name']) : [], 'locations' => $this->inventory->locations($actor)->where('is_active', true)->get(['id', 'name', 'branch_id']), 'technicians' => $this->technicians($actor)];
    }

    public function detail(Request $request, int $id): array
    {
        $u = $request->user();
        $job = $this->scope->job($u, $id);
        $finance = $this->scope->financial($u);
        $cost = $u->can('products.view_cost') && $u->can('inventory.view_valuation');
        $events = ServiceEvent::where('job_id', $job->id);
        if (! $u->can('service.diagnose') && ! $u->can('service.notes')) {
            $events->where(fn ($q) => $q->where('visibility', 'customer')->orWhereNotIn('action', ['note', 'diagnosis']));
        }if (! $finance) {
            $events->whereNotIn('action', ['deposit', 'deposit-release', 'deposit_released', 'invoice']);
        }
        $estimates = ServiceEstimate::where('job_id', $job->id)->orderByDesc('version')->paginate(10, ['*'], 'estimates_page')->through(function ($e) use ($finance) {
            $row = $e->only(['id', 'version', 'actor_name', 'created_at']);
            $row['lines'] = collect($e->lines)->map(fn ($l) => $finance ? $l : collect($l)->except(['unit_price', 'amount'])->all());
            if ($finance) {
                $row['total'] = $e->total;
                $row['currency'] = $e->currency;
            }$approval = ServiceApproval::where('estimate_id', $e->id)->first();
            $row['approval'] = $approval?->only($finance ? ['approved', 'channel', 'customer_name', 'note', 'recorded_at', 'actor_name'] : ['approved', 'channel', 'customer_name', 'recorded_at', 'actor_name']);

            return $row;
        });
        $reservations = ServiceReservation::select('service_reservations.*')->addSelect(['serial_number' => ProductSerial::select('number')->whereColumn('id', 'service_reservations.serial_id')->limit(1)])->where('job_id', $job->id)->withCasts(['serial_id' => 'integer'])->latest('id')->paginate(20, ['*'], 'reservations_page');
        $consumptions = ServiceConsumption::where('job_id', $job->id)->latest('id')->paginate(20, ['*'], 'consumptions_page')->through(fn ($c) => [...$c->only(['id', 'product_id', 'quantity', 'returned_quantity', 'installed', 'document_id', 'actor_name']), 'serials' => collect($c->serials)->map(fn ($s) => collect($s)->only(['id', 'number'])), ...$cost ? $c->only(['value', 'returned_value']) : []]);
        $deposits = $finance ? ServiceDeposit::where('job_id', $job->id)->latest('id')->paginate(20, ['id', 'collection_id', 'amount', 'remaining', 'allocated', 'released', 'actor_name'], 'deposits_page') : null;
        $invoice = $finance && $job->invoice_id ? SalesInvoice::where('company_id', $job->company_id)->findOrFail($job->invoice_id)->only(['id', 'reference', 'total', 'collected_amount', 'outstanding', 'credited_amount']) : null;

        return ['reworks' => $this->query($u)->where('parent_id', $job->id)->latest('id')->paginate(10, ['*'], 'reworks_page')->through(fn ($child) => $this->row($child, $u)), 'job' => [...$this->row($job, $u), 'current_estimate_id' => $job->estimate_id], 'events' => $events->latest('id')->paginate(20, ['id', 'action', 'reason', 'visibility', 'data', 'actor_name', 'created_at'], 'history_page'), 'estimates' => $estimates, 'reservations' => $reservations, 'consumptions' => $consumptions, 'deposits' => $deposits, 'invoice' => $invoice, 'photos' => ServicePhoto::where('job_id', $job->id)->get(['id', 'mime', 'size', 'created_at'])->map(fn ($p) => [...$p->toArray(), 'url' => route('service.photo', ['id' => $p->id])]), 'options' => $this->options($u)];
    }

    public function products(Request $r): array
    {
        $u = $r->user();
        $job = $r->filled('job_id') ? $this->scope->job($u, (int) $r->job_id) : null;
        $this->scope->access->allow($u, $u->can('service.estimates') ? 'service.estimates' : 'service.parts.consume');
        $query = Product::where('company_id', $this->scope->access->context->id())->where('is_active', true)->where(fn ($q) => $q->whereLike('name', '%'.mb_substr((string) $r->search, 0, 160).'%')->orWhereLike('sku', '%'.mb_substr((string) $r->search, 0, 160).'%'));

        return $query->with('unit')->orderBy('name')->limit(30)->get()->map(fn ($p) => [...$p->only(['id', 'name', 'sku', 'type']), 'unit' => $p->unit->code, 'quantity_precision' => $p->unit->quantity_precision, ...$this->scope->financial($u) ? ['selling_price' => $p->selling_price] : [], ...$job && $p->type !== 'service' ? ['available' => app(ReservationGuard::class)->available($job->company_id, $p->id, $job->location_id)] : []])->all();
    }

    public function serials(Request $r, int $id): array
    {
        $job = $this->scope->job($r->user(), (int) $r->job_id, 'service.parts.reserve');
        $q = ProductSerial::where('company_id', $job->company_id)->where('product_id', $id)->where('location_id', $job->location_id)->where('state', 'in_stock')->whereLike('number', '%'.mb_substr((string) $r->search, 0, 160).'%');
        app(ReservationGuard::class)->excludeReservedSerials($q, $job->company_id);

        return $q->orderBy('number')->paginate(30, ['id', 'number'])->toArray();
    }

    public function report(Request $r): array
    {
        $this->scope->access->allow($r->user(), 'service.reports');
        $q = $this->query($r->user());
        $status = (clone $q)->selectRaw('status,COUNT(*) AS count')->groupBy('status')->get();
        $workload = (clone $q)->whereNotIn('status', ['Delivered', 'Cancelled'])->selectRaw('technician_id,technician_name,COUNT(*) AS count')->groupBy('technician_id', 'technician_name')->get();
        $finance = [];
        if ($this->scope->financial($r->user())) {
            $ids = (clone $q)->select('id');
            $finance['approved_estimate_charges'] = SalesAccess::total(ServiceEstimate::whereIn('id', (clone $q)->where('status', '!=', 'Cancelled')->select('estimate_id'))->whereIn('id', ServiceApproval::where('approved', true)->select('estimate_id')), 'total');
            $invoice = SalesInvoice::whereIn('service_job_id', $ids);
            foreach (['total' => 'invoiced', 'collected_amount' => 'allocated_collections', 'outstanding' => 'outstanding'] as $c => $k) {
                $finance[$k] = SalesAccess::total(clone $invoice, $c);
            }$deposits = ServiceDeposit::whereIn('job_id', $ids);
            foreach (['amount' => 'deposits_earmarked_historically', 'remaining' => 'active_earmarks', 'released' => 'released_credits', 'allocated' => 'deposits_allocated'] as $c => $k) {
                $finance[$k] = SalesAccess::total(clone $deposits, $c);
            }
        }

        return ['status' => $status, 'workload' => $workload, 'finance' => $finance, ...$this->index($r)];
    }
}
