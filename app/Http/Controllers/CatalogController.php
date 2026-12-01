<?php

namespace App\Http\Controllers;

use App\CatalogService;
use App\CompanyContext;
use App\Http\Requests\CatalogRequest;
use App\Http\Requests\InventoryIndexRequest;
use App\InventoryRead;
use App\Models\Product;
use App\Models\PurchaseOrderLine;
use App\Models\StockDocumentLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __construct(private CompanyContext $context, private CatalogService $catalog, private InventoryRead $read) {}

    public function index(Request $request, string $section): Response
    {
        $company = $this->context->id();
        Gate::authorize('catalog.'.$section.'.manage');
        $class = $this->catalog->model($section);
        $search = mb_substr((string) $request->query('search', ''), 0, 160);
        $sort = in_array($request->query('sort'), ['oldest', 'name'], true) ? $request->query('sort') : 'newest';
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '';
        $query = $class::where('company_id', $company)->when($search !== '', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($search).'%']))->when($status, fn ($q) => $q->where('is_active', $status === 'active'));

        return Inertia::render('catalog/setup', ['section' => $section, 'records' => $query->orderBy($sort === 'name' ? 'name' : 'id', $sort === 'newest' ? 'desc' : 'asc')->orderBy('id')->paginate(15)->withQueryString(), 'filters' => compact('search', 'sort', 'status')]);
    }

    public function save(CatalogRequest $request, string $section, ?int $id = null): RedirectResponse
    {
        $this->catalog->saveSetup($request->user(), $section, $request->validated(), $id);

        return back()->with('success', 'Catalog record saved.');
    }

    public function products(InventoryIndexRequest $request): Response
    {
        $this->context->id();
        Gate::authorize('products.view');

        return Inertia::render('catalog/products', $this->read->productList($request));
    }

    public function form(Request $request, ?int $id = null): Response
    {
        $this->context->id();
        Gate::authorize('products.view');
        Gate::authorize($id ? 'products.update' : 'products.create');
        $product = $id ? Product::where('company_id', $this->context->id())->findOrFail($id) : null;

        return Inertia::render('catalog/product-form', ['product' => $product ? [...$this->read->product($product, $request->user()), 'has_history' => StockDocumentLine::where('product_id', $product->id)->whereHas('document', fn ($q) => $q->where('state', 'posted'))->exists() || (Schema::hasTable('purchase_order_lines') && PurchaseOrderLine::where('product_id', $product->id)->whereHas('order', fn ($q) => $q->whereNotNull('confirmed_at'))->exists())] : null, 'options' => $this->read->catalogOptions()]);
    }

    public function saveProduct(CatalogRequest $request, ?int $id = null): RedirectResponse
    {
        if ($id) {
            Gate::authorize('update', Product::where('company_id', $this->context->id())->findOrFail($id));
        }
        $product = $this->catalog->saveProduct($request->user(), $request->validated(), $id);

        return to_route('products.show', $product->id)->with('success', 'Product saved.');
    }

    public function show(InventoryIndexRequest $request, int $id): Response
    {
        $product = Product::where('company_id', $this->context->id())->findOrFail($id);
        Gate::authorize('view', $product);

        return Inertia::render('catalog/product', $this->read->productDetail($request, $product));
    }
}
