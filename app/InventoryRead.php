<?php

namespace App;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InventoryRead
{
    public function __construct(private CompanyContext $context, private InventoryService $inventory) {}

    public function filters(Request $request): array
    {
        return collect(['search' => '', 'sort' => 'newest', 'status' => '', 'type' => '', 'kind' => '', 'location_id' => '', 'product_id' => ''])
            ->map(fn (string $default, string $key): string => is_scalar($request->query($key)) ? (string) $request->query($key) : $default)->all();
    }

    public function locations(User $user): mixed
    {
        return StockLocation::where('company_id', $this->context->id())->whereIn('branch_id', $this->context->branches($user)->select('branches.id'))
            ->when($this->context->branch, fn ($q) => $q->where('branch_id', $this->context->branch->id));
    }

    private function locationIds(Request $request): mixed
    {
        if ($request->query('location_id')) {
            $this->inventory->location($request->user(), (int) $request->query('location_id'));
        }

        return $this->locations($request->user())->when($request->query('location_id'), fn ($q) => $q->whereKey((int) $request->query('location_id')))->pluck('id');
    }

    public function catalogOptions(): array
    {
        return [
            'categories' => Category::where('company_id', $this->context->id())->orderBy('name')->get(['id', 'name', 'is_active']),
            'brands' => Brand::where('company_id', $this->context->id())->orderBy('name')->get(['id', 'name', 'is_active']),
            'units' => Unit::where('company_id', $this->context->id())->orderBy('name')->get(['id', 'name', 'code', 'is_active', 'quantity_precision']),
        ];
    }

    public function product(Product $product, User $user): array
    {
        $product->loadMissing(['category', 'brand', 'unit']);

        return [
            'id' => $product->id, 'name' => $product->name, 'description' => $product->description,
            'sku' => $product->sku, 'barcode' => $product->barcode, 'type' => $product->type,
            'category_id' => $product->category_id, 'brand_id' => $product->brand_id, 'unit_id' => $product->unit_id,
            'category' => $product->category->name, 'brand' => $product->brand->name, 'unit' => $product->unit->code,
            'quantity_precision' => $product->unit->quantity_precision, 'selling_price' => InventoryDecimal::money((string) $product->selling_price),
            'low_stock_threshold' => InventoryDecimal::quantity((string) $product->low_stock_threshold),
            'warranty_months' => $product->warranty_months, 'is_active' => $product->is_active,
            ...$user->can('products.view_cost') ? ['default_receipt_cost' => $product->default_receipt_cost === null ? null : InventoryDecimal::value((string) $product->default_receipt_cost)] : [],
        ];
    }

    public function productList(Request $request): array
    {
        $filters = $this->filters($request);
        $query = Product::with(['category', 'brand', 'unit'])->where('company_id', $this->context->id());
        if ($filters['search'] !== '') {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn (Builder $q) => $q->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(sku) LIKE ?', [$term])->orWhereRaw('LOWER(barcode) LIKE ?', [$term]));
        }
        $query->when($filters['type'], fn ($q) => $q->where('type', $filters['type']));
        if (in_array($filters['status'], ['active', 'inactive'], true)) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        $sort = in_array($filters['sort'], ['name', 'sku'], true) ? $filters['sort'] : 'id';

        return ['filters' => $filters, 'records' => $query->orderBy($sort, $filters['sort'] === 'newest' ? 'desc' : 'asc')->orderBy('id')->paginate(15)->withQueryString()->through(fn (Product $product) => $this->product($product, $request->user()))];
    }

    public function balances(Request $request, ?int $productId = null, bool $low = false): mixed
    {
        $filters = $this->filters($request);
        $query = DB::table('products as p')->join('stock_locations as l', 'l.company_id', '=', 'p.company_id')
            ->join('branches as br', 'br.id', '=', 'l.branch_id')
            ->leftJoin('inventory_balances as b', fn ($join) => $join->on('b.product_id', '=', 'p.id')->on('b.location_id', '=', 'l.id')->on('b.company_id', '=', 'p.company_id'))
            ->where('p.company_id', $this->context->id())->where('p.type', '!=', 'service')->whereIn('l.id', $this->locationIds($request));
        $query->when($productId ?? ($filters['product_id'] ?: null), fn ($q, $id) => $q->where('p.id', $id));
        if ($filters['search']) {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(p.name) LIKE ?', [$term])->orWhereRaw('LOWER(p.sku) LIKE ?', [$term]));
        }
        if ($low) {
            $query->where('p.is_active', true)->where('l.is_active', true)->where('br.is_active', true);
            if (DB::getDriverName() === 'sqlite') {
                DB::connection()->getPdo()->sqliteCreateFunction('stock_compare', fn ($a, $b): int => InventoryDecimal::of((string) $a)->compareTo((string) $b), 2);
                $query->whereRaw("stock_compare(p.low_stock_threshold, '0') > 0 AND stock_compare(COALESCE(b.quantity, '0'), p.low_stock_threshold) <= 0");
            } else {
                $query->where('p.low_stock_threshold', '>', 0)->whereRaw('COALESCE(b.quantity, 0) <= p.low_stock_threshold');
            }
        }
        $query->select(['p.id as product_id', 'p.name', 'p.sku', 'p.type', 'p.low_stock_threshold', 'l.id as location_id', 'l.name as location', 'br.name as branch'])
            ->selectRaw("COALESCE(b.quantity, '0') as quantity, COALESCE(b.value, '0') as stock_value");

        app(ReservationGuard::class)->addReserved($query, 'p.company_id', 'p.id', 'l.id');

        return $query->orderBy(match ($filters['sort']) {
            'name' => 'p.name', 'sku' => 'p.sku', default => 'p.id'
        }, $filters['sort'] === 'newest' ? 'desc' : 'asc')->orderBy('p.id')->orderBy('l.id')->paginate(15)->withQueryString()->through(function ($row) use ($request) {
            $quantity = InventoryDecimal::quantity((string) $row->quantity);
            $value = InventoryDecimal::value((string) $row->stock_value);

            return [
                'id' => $row->product_id.':'.$row->location_id, 'product_id' => $row->product_id, 'name' => $row->name,
                'sku' => $row->sku, 'type' => $row->type, 'location_id' => $row->location_id, 'location' => $row->location, 'branch' => $row->branch,
                'reserved' => InventoryDecimal::quantity((string) $row->reserved_quantity), 'available' => InventoryDecimal::quantity((string) InventoryDecimal::of($quantity)->minus((string) $row->reserved_quantity)), 'quantity' => $quantity, 'low_stock_threshold' => InventoryDecimal::quantity((string) $row->low_stock_threshold),
                'low_stock' => InventoryDecimal::of((string) $row->low_stock_threshold)->isPositive() && InventoryDecimal::of($quantity)->isLessThanOrEqualTo((string) $row->low_stock_threshold),
                ...$this->inventory->valuation($request->user()) ? ['value' => $value, 'display_value' => InventoryDecimal::money($value), ...($row->type === 'stock' ? ['average_cost' => InventoryDecimal::average($value, $quantity)] : [])] : [],
            ];
        });
    }

    public function movements(Request $request, ?int $productId = null, ?int $serialId = null): mixed
    {
        $filters = $this->filters($request);
        $query = StockMovement::with(['document', 'product', 'location', 'serial'])->where('company_id', $this->context->id())->whereIn('location_id', $this->locationIds($request));
        $query->when($productId ?? ($filters['product_id'] ?: null), fn ($q, $id) => $q->where('product_id', $id));
        $query->when($serialId, fn ($q) => $q->where('serial_id', $serialId));
        if ($filters['search']) {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn ($q) => $q->whereHas('product', fn ($p) => $p->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(sku) LIKE ?', [$term]))->orWhereHas('document', fn ($d) => $d->whereRaw('LOWER(reference) LIKE ?', [$term]))->orWhereHas('serial', fn ($s) => $s->whereRaw('LOWER(number) LIKE ?', [$term])));
        }

        return $query->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString()->through(fn ($entry) => [
            'id' => $entry->id, 'product_id' => $entry->product_id, 'name' => $entry->product->name, 'sku' => $entry->product->sku,
            'document_id' => $entry->document_id, 'reference' => $entry->document->reference, 'kind' => $entry->document->kind,
            'effective_date' => $entry->document->effective_date->toDateString(), 'location' => $entry->location->name,
            'serial_id' => $entry->serial_id, 'serial' => $entry->serial?->number,
            'quantity_delta' => InventoryDecimal::quantity((string) $entry->quantity_delta), 'resulting_quantity' => InventoryDecimal::quantity((string) $entry->resulting_quantity),
            'actor_name' => $entry->actor_name, 'created_at' => $entry->created_at, 'reverses_entry_id' => $entry->reverses_entry_id,
            ...$this->inventory->valuation($request->user()) ? ['value_delta' => InventoryDecimal::value((string) $entry->value_delta), 'display_value_delta' => InventoryDecimal::money((string) $entry->value_delta), 'resulting_value' => InventoryDecimal::value((string) $entry->resulting_value)] : [],
        ]);
    }

    public function document(StockDocument $document, User $user, bool $detail = false): array
    {
        $document->loadMissing('location', 'reversal');
        $purchaseOrder = $document->kind === 'purchase' && $user->can('purchases.view') ? ['purchase_order_id' => $document->purchase_order_id] : [];
        $dto = $purchaseOrder + $document->only(['id', 'reference', 'kind', 'state', 'reason', 'actor_name', 'posted_by_name', 'posted_at', 'reversed_at', 'created_at', 'reversal_of_id']);
        $dto += ['location_id' => $document->location_id, 'location' => $document->location->name, 'effective_date' => $document->effective_date->toDateString(), 'reversal_id' => $document->reversal?->id];
        if ($detail) {
            $document->loadMissing('lines.product');
            $dto['can_post'] = $document->state === 'draft' && Gate::forUser($user)->allows('post', $document);
            $dto['can_reverse'] = $document->state === 'posted' && ! $document->reversed_at && $document->kind !== 'reversal' && Gate::forUser($user)->allows('reverse', $document);
            $dto['lines'] = $document->lines->map(fn ($line) => [
                'id' => $line->id, 'product_id' => $line->product_id, 'name' => $line->product->name, 'sku' => $line->product->sku,
                'product_type' => $line->product_type, 'quantity' => InventoryDecimal::quantity((string) $line->quantity),
                'before_quantity' => $line->before_quantity, 'after_quantity' => $line->after_quantity,
                'serials' => collect($line->serials)->map(fn ($serial) => ['number' => $serial['number'], ...$this->inventory->valuation($user) && isset($serial['cost']) ? ['cost' => $serial['cost']] : []])->all(),
                'restore_reversed_serials' => $line->restore_reversed_serials,
                ...$this->inventory->valuation($user) ? $line->only(['unit_cost', 'value_change', 'before_value', 'after_value']) : [],
            ]);
            if ($this->inventory->valuation($user) && $document->state === 'posted') {
                $value = InventoryDecimal::of('0');
                foreach ($document->lines as $line) {
                    $value = $value->plus($line->value_change);
                }
                $dto['value_change'] = InventoryDecimal::value((string) $value);
                $dto['display_value_change'] = InventoryDecimal::money((string) $value);
            }
        }

        return $dto;
    }

    public function documentList(Request $request): mixed
    {
        $filters = $this->filters($request);
        $query = StockDocument::with('location', 'reversal')->where('company_id', $this->context->id())->whereIn('location_id', $this->locationIds($request));
        $query->when($filters['kind'], fn ($q) => $q->where('kind', $filters['kind']));
        if ($filters['status'] === 'reversed') {
            $query->whereNotNull('reversed_at');
        } elseif (in_array($filters['status'], ['draft', 'posted'], true)) {
            $query->where('state', $filters['status']);
        }
        $query->when($filters['search'], fn ($q) => $q->whereRaw('LOWER(reference) LIKE ?', ['%'.mb_strtolower($filters['search']).'%']));

        return $query->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString()->through(fn ($doc) => $this->document($doc, $request->user()));
    }

    public function serial(ProductSerial $serial, User $user): array
    {
        $serial->loadMissing('product', 'location');

        return [
            'id' => $serial->id, 'product_id' => $serial->product_id, 'name' => $serial->product->name, 'sku' => $serial->product->sku, 'number' => $serial->number,
            'location' => $serial->location->name, 'state' => $serial->state, 'receipt_reversed' => $serial->receipt_reversed,
            ...$this->inventory->valuation($user) ? ['receipt_cost' => InventoryDecimal::value((string) $serial->receipt_cost)] : [],
        ];
    }

    public function serialList(Request $request): mixed
    {
        $filters = $this->filters($request);
        $query = ProductSerial::with('product', 'location')->where('company_id', $this->context->id())->whereIn('location_id', $this->locationIds($request));
        $query->when($filters['product_id'], fn ($q) => $q->where('product_id', $filters['product_id']));
        $query->when($filters['search'], fn ($q) => $q->whereRaw('LOWER(number) LIKE ?', ['%'.mb_strtolower($filters['search']).'%']));
        if (in_array($filters['status'], ['in_stock', 'adjusted_out'], true)) {
            $query->where('state', $filters['status']);
        }

        return $query->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString()->through(fn ($serial) => $this->serial($serial, $request->user()));
    }

    public function productDetail(Request $request, Product $product): array
    {
        $tab = $request->query('tab') === 'ledger' ? 'ledger' : 'balances';
        if ($tab === 'ledger') {
            Gate::authorize('inventory.view');
            Gate::authorize('inventory.ledger.view');
        }

        return [
            'product' => $this->product($product, $request->user()), 'tab' => $tab,
            'records' => $product->type === 'service' || ! $request->user()->can('inventory.view') ? null : ($tab === 'ledger' ? $this->movements($request, $product->id) : $this->balances($request, $product->id)),
            'filters' => $this->filters($request), 'locations' => $request->user()->can('inventory.view') ? $this->locations($request->user())->get(['id', 'name', 'is_active']) : [],
        ];
    }
}
