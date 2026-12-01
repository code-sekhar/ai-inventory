<?php

namespace App\Http\Controllers;

use App\CompanyContext;
use App\Http\Requests\InventoryIndexRequest;
use App\Http\Requests\StockDocumentRequest;
use App\InventoryRead;
use App\InventoryService;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(private CompanyContext $context, private InventoryRead $read, private InventoryService $inventory) {}

    public function index(InventoryIndexRequest $request, string $section = 'overview'): Response
    {
        if ($section === 'ledger') {
            Gate::authorize('inventory.ledger.view');
        }
        $records = match ($section) {
            'overview' => $this->read->balances($request), 'low-stock' => $this->read->balances($request, low: true),
            'ledger' => $this->read->movements($request), 'documents' => $this->read->documentList($request), 'serials' => $this->read->serialList($request),
        };

        return Inertia::render('inventory/index', ['section' => $section, 'records' => $records, 'filters' => $this->read->filters($request), 'locations' => $this->read->locations($request->user())->get(['id', 'name', 'is_active'])]);
    }

    public function create(Request $request): Response
    {
        $this->context->id();
        $kind = in_array($request->query('kind'), ['opening', 'positive', 'negative'], true) ? $request->query('kind') : 'opening';
        $this->inventory->operation($request->user(), $kind);
        $products = Product::with('unit')->where('company_id', $this->context->id())->where('is_active', true)->where('type', '!=', 'service')->orderBy('name')->get();

        return Inertia::render('inventory/document-form', [
            'kind' => $kind, 'today' => now($this->context->company->timezone)->toDateString(),
            'locations' => $this->read->locations($request->user())->where('is_active', true)->whereHas('branch', fn ($q) => $q->where('is_active', true))->get(['id', 'name']),
            'products' => $products->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'type' => $p->type, 'unit' => $p->unit->code, 'quantity_precision' => $p->unit->quantity_precision,
                ...$this->inventory->valuation($request->user()) ? ['default_receipt_cost' => $p->default_receipt_cost] : [],
            ]),
        ]);
    }

    public function store(StockDocumentRequest $request): RedirectResponse
    {
        $document = $this->inventory->draft($request->user(), $request->validated());

        return to_route('inventory.documents.show', $document->id)->with('success', 'Draft saved. Review the document before posting.');
    }

    public function show(Request $request, int $id): Response
    {
        $document = StockDocument::where('company_id', $this->context->id())->findOrFail($id);
        Gate::authorize('view', $document);

        return Inertia::render('inventory/document', ['document' => $this->read->document($document, $request->user(), true)]);
    }

    public function post(StockDocumentRequest $request, int $id): RedirectResponse
    {
        $document = $this->inventory->post($request->user(), $id);

        return to_route('inventory.documents.show', $document->id)->with('success', 'Document posted. Stock and ledger are updated.');
    }

    public function reverse(StockDocumentRequest $request, int $id): RedirectResponse
    {
        $document = $this->inventory->reverse($request->user(), $id, $request->validated('reason'), $request->validated('request_key'));

        return to_route('inventory.documents.show', $document->id)->with('success', 'Compensating document posted. Original history is preserved.');
    }

    public function serial(InventoryIndexRequest $request, int $id): Response
    {
        $serial = ProductSerial::where('company_id', $this->context->id())->findOrFail($id);
        Gate::authorize('inventory.view');
        Gate::authorize('inventory.ledger.view');
        $this->inventory->location($request->user(), $serial->location_id);

        return Inertia::render('inventory/serial', ['serial' => $this->read->serial($serial, $request->user()), 'records' => $this->read->movements($request, serialId: $serial->id)]);
    }
}
