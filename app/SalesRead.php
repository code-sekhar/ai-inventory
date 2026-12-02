<?php

namespace App;

use App\Models\CashEntry;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\CustomerAllocation;
use App\Models\CustomerCollection;
use App\Models\CustomerRefund;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\PosCart;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class SalesRead
{
    public function __construct(private SalesAccess $access, private InventoryRead $inventory, private InventoryService $stock) {}

    public function permission(string $section): string
    {
        return match ($section) {
            'customers' => 'customers.view','registers','sessions' => 'registers.view','carts' => 'pos.use','invoices' => 'sales.view','collections' => 'collections.view','returns' => 'returns.view','refunds' => 'refunds.view','receivables' => 'receivables.view','reports' => 'sales.reports',default => abort(404)
        };
    }

    public function query(Request $request, string $section): Builder
    {
        $u = $request->user();
        $this->access->allow($u, $this->permission($section));
        $class = match ($section) {
            'customers' => Customer::class,'registers' => CashRegister::class,'sessions' => RegisterSession::class,'carts' => PosCart::class,'invoices','reports','receivables' => SalesInvoice::class,'collections' => CustomerCollection::class,'returns' => SalesReturn::class,'refunds' => CustomerRefund::class
        };
        $q = $this->access->scope($class::query(), $u, $section !== 'customers');
        if ($section === 'sessions' && ! $u->can('registers.manage') && ! $u->can('registers.reports')) {
            $q->where('cashier_id', $u->id);
        }
        if ($section === 'carts' && ! $u->can('pos.carts.manage')) {
            $q->where('owner_id', $u->id);
        }
        if ($section === 'carts') {
            $q->where('state', 'held');
        }
        if ($section === 'receivables') {
            $q->where('state', 'posted');
            $this->positive($q, 'outstanding');
        }

        return $q;
    }

    private function positive(Builder $q, string $field): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('sales_positive', fn ($s) => InventoryDecimal::of((string) $s)->isPositive() ? 1 : 0, 1);
            $q->whereRaw("sales_positive($field)=1");
        } else {
            $q->where($field, '>', 0);
        }
    }

    public function index(Request $r, string $section): array
    {
        $q = $this->query($r, $section);
        $filters = ['search' => is_string($r->search) ? mb_substr($r->search, 0, 160) : '', 'status' => is_string($r->status) ? $r->status : '', 'sort' => $r->sort === 'oldest' ? 'oldest' : 'newest'];
        if ($filters['search']) {
            $q->where(function ($q) use ($section, $filters) {
                foreach (in_array($section, ['customers', 'registers']) ? ['name', 'code'] : ($section === 'carts' ? ['name'] : ['actor_name', in_array($section, ['sessions']) ? 'cashier_name' : 'reference']) as $col) {
                    $q->orWhereLike($col, '%'.$filters['search'].'%');
                }
            });
        }
        if ($filters['status']) {
            in_array($section, ['customers', 'registers']) ? $q->where('is_active', $filters['status'] === 'active') : $q->where('state', $filters['status']);
        }
        if ($r->filled('customer_id')) {
            $this->access->record(Customer::class, (int) $r->customer_id);
            if (! in_array($section, ['customers', 'registers', 'sessions', 'carts'])) {
                $q->where('customer_id', (int) $r->customer_id);
            }
        }
        $summary = $section === 'reports' ? $this->summary($r) : [];
        $records = $q->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')->paginate(20)->withQueryString()->through(fn ($row) => $this->row($row, $section));

        return compact('records', 'filters', 'summary');
    }

    public function row($row, string $section): array
    {
        $fields = match ($section) {
            'customers' => ['id', 'code', 'name', 'phone', 'email', 'address', 'is_active'],
            'registers' => ['id', 'branch_id', 'name', 'code', 'is_active'],
            'sessions' => ['id', 'branch_id', 'register_id', 'cashier_id', 'cashier_name', 'state', 'currency', 'opening_float', 'expected_cash', 'closing_count', 'variance', 'opened_at', 'closed_at', 'closed_by', 'close_reason'],
            'carts' => ['id', 'branch_id', 'owner_id', 'name', 'state', 'version', 'location_id', 'updated_at'],
            'invoices','receivables','reports' => ['service_job_id', 'id', 'reference', 'branch_id', 'customer_id', 'customer_snapshot', 'state', 'currency', 'total', 'collected_amount', 'credited_amount', 'outstanding', 'posted_at', 'actor_name'],
            'collections' => ['id', 'branch_id', 'customer_id', 'sale_id', 'session_id', 'reference', 'currency', 'state', 'earmarked_amount', 'amount', 'method', 'tendered', 'change_amount', 'allocated_amount', 'unallocated_amount', 'refunded_amount', 'reversed_amount', 'recorded_at', 'actor_name', 'notes', 'reversal_reason'],
            'returns' => ['id', 'reference', 'branch_id', 'customer_id', 'sale_id', 'state', 'currency', 'reason', 'total', 'receivable_applied', 'refundable_amount', 'refunded_amount', 'actor_name', 'posted_at'],
            'refunds' => ['id', 'reference', 'branch_id', 'return_id', 'customer_id', 'sale_id', 'currency', 'amount', 'method', 'reason', 'actor_name', 'created_at']
        };

        return $row->only($fields);
    }

    private function lines(SalesInvoice $sale): array
    {
        return $sale->lines()->orderBy('position')->get()->map(fn ($l) => [...$l->only(['id', 'product_id', 'name', 'sku', 'product_type', 'unit_code', 'quantity_precision', 'quantity', 'unit_price', 'gross', 'line_discount', 'order_discount', 'net', 'returned_quantity', 'returned_credit']), 'serials' => collect($l->serials)->map(fn ($s) => collect($s)->only(['id', 'number']))])->all();
    }

    public function show(Request $r, string $section, int $id): array
    {
        abort_unless(in_array($section, ['customers', 'registers', 'sessions', 'invoices', 'collections', 'returns', 'refunds', 'carts']), 404);
        $row = $this->query($r, $section)->findOrFail($id);
        $record = $this->row($row, $section);
        if ($section === 'invoices') {
            Gate::forUser($r->user())->authorize('view', $row);
        }
        $extra = [];
        $u = $r->user();
        if ($section === 'customers') {
            $extra['statement'] = $u->can('receivables.view') ? $this->summary($r, $id) : null;
            $extra['history'] = $u->can('sales.view') ? $this->query($r, 'invoices')->where('customer_id', $id)->latest('id')->paginate(15)->withQueryString()->through(fn ($s) => $this->row($s, 'invoices')) : null;
        }
        if ($section === 'invoices') {
            $record += $row->only(['company_snapshot', 'branch_snapshot', 'location_name', 'notes', 'gross', 'line_discount', 'order_discount']);
            $record['lines'] = $this->lines($row);
            $extra['allocations'] = $u->can('collections.view') ? CustomerAllocation::where('company_id', $this->access->context->id())->where('sale_id', $id)->latest('id')->paginate(15, ['id', 'collection_id', 'sale_id', 'amount', 'reversed_amount', 'actor_name']) : null;
            $extra['returns'] = $u->can('returns.view') ? $this->query($r, 'returns')->where('sale_id', $id)->paginate(15)->through(fn ($s) => $this->row($s, 'returns')) : null;
        }
        if ($section === 'collections') {
            $extra['allocations'] = $u->can('sales.view') ? CustomerAllocation::where('company_id', $this->access->context->id())->where('collection_id', $id)->latest('id')->paginate(15, ['id', 'collection_id', 'sale_id', 'amount', 'reversed_amount', 'actor_name']) : null;
        }
        if ($section === 'returns') {
            $record['lines'] = $row->lines()->get()->map(fn ($l) => [...$l->only(['id', 'sale_line_id', 'quantity', 'credit', 'disposition']), 'serials' => collect($l->serials)->map(fn ($s) => collect($s)->only(['id', 'number']))]);
        }
        if ($section === 'sessions') {
            $extra['entries'] = CashEntry::where('company_id', $row->company_id)->where('session_id', $id)->latest('id')->paginate(20, ['id', 'kind', 'amount', 'reason', 'actor_name', 'created_at']);
        }
        if ($section === 'registers') {
            $extra['history'] = $this->query($r, 'sessions')->where('register_id', $id)->latest('id')->paginate(15)->through(fn ($s) => $this->row($s, 'sessions'));
        }
        if ($section === 'carts') {
            $this->access->cartOwner($u, $row);
            $record['payload'] = $row->payload;
        }

        return ['record' => $record, ...$extra, 'options' => $this->options($r)];
    }

    public function summary(Request $r, ?int $customerId = null): array
    {
        $this->access->allow($r->user(), $customerId ? 'receivables.view' : 'sales.reports');
        $result = [];
        foreach (['invoices' => [SalesInvoice::class, ['total' => 'sales_total', 'credited_amount' => 'return_credits', 'outstanding' => 'gross_unpaid']], 'collections' => [CustomerCollection::class, ['amount' => 'recorded_collections', 'unallocated_amount' => 'unallocated_credits', 'allocated_amount' => 'active_allocations', 'refunded_amount' => 'funded_refunds']], 'refunds' => [CustomerRefund::class, ['amount' => 'recorded_refunds']]] as $section => [$class,$columns]) {
            $q = $this->access->scope($class::query(), $r->user());
            if ($customerId) {
                $q->where('customer_id', $customerId);
            }if ($section !== 'refunds') {
                $q->where('state', 'posted');
            }
            if ($section === 'collections' && Schema::hasColumn('customer_collections', 'earmarked_amount')) {
                $columns['earmarked_amount'] = 'job_earmarked_deposits';
            }
            foreach ($columns as $col => $label) {
                $result[$label] = SalesAccess::total(clone $q, $col);
            }
        }

        return $result;
    }

    public function options(Request $r): array
    {
        $u = $r->user();
        $c = $this->access->context;

        return ['cashiers' => $u->can('registers.manage') ? User::whereIn('id', Membership::where('company_id', $c->id())->select('user_id'))->orderBy('name')->limit(100)->get(['id', 'name']) : [], 'branches' => $c->branches($u)->when($c->branch, fn ($q) => $q->whereKey($c->branch->id))->get(['id', 'name']), 'locations' => $this->inventory->locations($u)->where('is_active', true)->get(['id', 'name', 'branch_id']), 'sessions' => $u->can('registers.use') ? $this->access->scope(RegisterSession::query(), $u)->where('state', 'open')->when(! $u->can('registers.manage'), fn ($q) => $q->where('cashier_id', $u->id))->limit(100)->get(['id', 'register_id', 'branch_id', 'cashier_name']) : [], 'registers' => $u->can('registers.view') ? $this->access->scope(CashRegister::query(), $u)->where('is_active', true)->limit(100)->get(['id', 'name', 'code', 'branch_id']) : []];
    }

    public function form(Request $r, string $section, ?int $id): array
    {
        $permission = match ($section) {
            'customers' => $id ? 'customers.manage' : 'customers.create','registers' => 'registers.manage','sessions' => 'registers.open','collections' => 'collections.create','refunds' => 'refunds.post','returns' => 'returns.post',default => abort(404)
        };
        $this->access->allow($r->user(), $permission);
        $record = $id ? $this->row($this->query($r, $section)->findOrFail($id), $section) : null;

        return ['record' => $record, 'options' => $this->options($r)];
    }

    public function pos(Request $r): array
    {
        $this->access->allow($r->user(), 'pos.use');
        $cart = null;
        if ($r->filled('cart_id')) {
            $cart = $this->access->record(PosCart::class, (int) $r->cart_id);
            $this->access->cartOwner($r->user(), $cart);
            if ($cart->state !== 'held') {
                SalesAccess::fail('This cart has already been checked out.');
            }
        }

        $cartData = null;
        if ($cart) {
            $payload = $cart->payload;
            $products = Product::where('company_id', $this->access->context->id())->whereIn('id', array_column($payload['lines'], 'product_id'))->get(['id', 'name', 'type'])->keyBy('id');
            $payload['lines'] = array_map(fn ($line) => [...$line, 'name' => $products->get($line['product_id'])?->name ?? 'Unavailable product', 'type' => $products->get($line['product_id'])?->type], $payload['lines']);
            $cartData = [...$this->row($cart, 'carts'), 'payload' => $payload];
        }

        return ['options' => $this->options($r), 'cart' => $cartData];
    }

    public function search(Request $r, string $resource): array
    {
        $this->access->allow($r->user(), match ($resource) {
            'products' => 'pos.use','customers' => 'customers.view','invoices' => 'sales.view','returns' => 'returns.view',default => abort(404)
        });
        $search = mb_substr((string) $r->query('search', ''), 0, 160);
        if ($resource === 'customers') {
            return Customer::where('company_id', $this->access->context->id())->where('is_active', true)->where(fn ($q) => $q->whereLike('name', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%')->orWhereLike('phone', '%'.$search.'%'))->orderBy('name')->limit(20)->get(['id', 'name', 'code', 'phone'])->toArray();
        }
        if (in_array($resource, ['invoices', 'returns'])) {
            return $this->query($r, $resource)->where('state', 'posted')->whereLike('reference', '%'.$search.'%')->when($r->filled('branch_id'), fn ($q) => $q->where('branch_id', (int) $r->branch_id))->when($r->filled('customer_id'), fn ($q) => $q->where('customer_id', (int) $r->customer_id))->orderByDesc('id')->limit(20)->get()->map(fn ($row) => $this->row($row, $resource))->all();
        }
        abort_unless($resource === 'products', 404);
        $location = $this->stock->location($r->user(), (int) $r->query('location_id'));

        $query = Product::select('products.*')->addSelect(['on_hand' => InventoryBalance::select('quantity')->whereColumn('product_id', 'products.id')->whereColumn('company_id', 'products.company_id')->where('location_id', $location->id)->limit(1)])->where('company_id', $this->access->context->id())->where('is_active', true)->where(fn ($q) => $q->whereLike('name', '%'.$search.'%')->orWhereLike('sku', '%'.$search.'%')->orWhere('barcode', $search))->with('unit');
        app(ReservationGuard::class)->addReserved($query, 'products.company_id', 'products.id', $location->id);

        return $query->orderBy('name')->limit(20)->get()->map(fn ($p) => [...$p->only(['id', 'name', 'sku', 'barcode', 'type', 'selling_price']), 'unit_code' => $p->unit->code, 'quantity_precision' => $p->unit->quantity_precision, 'reserved' => $p->type === 'service' ? null : InventoryDecimal::quantity((string) $p->reserved_quantity), 'available' => $p->type === 'service' ? null : InventoryDecimal::quantity((string) InventoryDecimal::of((string) ($p->on_hand ?? '0'))->minus((string) $p->reserved_quantity)), 'on_hand' => $p->type === 'service' ? null : $p->on_hand ?? '0.000000'])->all();
    }

    public function serials(Request $r, int $id): array
    {
        $this->access->allow($r->user(), 'pos.use');
        $this->access->record(Product::class, $id);
        $loc = $this->stock->location($r->user(), (int) $r->query('location_id'));
        $search = mb_substr((string) $r->query('search', ''), 0, 160);

        $query = ProductSerial::where('company_id', $this->access->context->id())->where('product_id', $id)->where('location_id', $loc->id)->where('state', 'in_stock')->whereLike('number', '%'.$search.'%');
        app(ReservationGuard::class)->excludeReservedSerials($query, $this->access->context->id());

        return $query->orderBy('number')->paginate(30, ['id', 'number'])->toArray();
    }

    public function print(Request $r, int $id): array
    {
        $this->access->allow($r->user(), 'sales.print');
        $sale = $this->query($r, 'invoices')->where('state', 'posted')->findOrFail($id);

        Gate::forUser($r->user())->authorize('view', $sale);

        return ['invoice' => $sale->print_snapshot, 'thermal' => $r->query('format') === 'thermal'];
    }
}
