<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalesRequest;
use App\Models\CustomerAllocation;
use App\RegisterService;
use App\SalesAccess;
use App\SalesCalculator;
use App\SalesFinanceService;
use App\SalesRead;
use App\SalesReturnService;
use App\SalesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function __construct(private SalesAccess $access, private SalesService $sales, private SalesCalculator $calculator, private SalesFinanceService $finance, private SalesReturnService $returns, private RegisterService $registers, private SalesRead $read) {}

    public function pos(Request $request): Response
    {
        $this->access->allow($request->user(), 'pos.use');

        return Inertia::render('sales/pos', $this->read->pos($request));
    }

    public function search(Request $request, string $resource): JsonResponse
    {
        return response()->json($this->read->search($request, $resource));
    }

    public function serials(Request $request, int $id): JsonResponse
    {
        return response()->json($this->read->serials($request, $id));
    }

    public function quote(SalesRequest $request): JsonResponse
    {
        return response()->json($this->calculator->publicQuote($request->user(), $request->validated()));
    }

    public function checkout(SalesRequest $request): RedirectResponse
    {
        $record = $this->sales->checkout($request->user(), $request->validated());

        return to_route('sales.show', ['section' => 'invoices', 'id' => $record->id])->with('success', 'Sale posted. Manual payments recorded; stock updated atomically.');
    }

    public function quickCustomer(SalesRequest $request): JsonResponse
    {
        return response()->json($this->sales->customer($request->user(), $request->validated())->only(['id', 'name', 'code', 'phone']), 201);
    }

    public function hold(SalesRequest $request, ?int $id = null): RedirectResponse
    {
        $record = $this->sales->cart($request->user(), $request->validated(), $id);

        return to_route('pos.index', ['cart_id' => $record->id])->with('success', 'Cart held without reserving stock.');
    }

    public function index(Request $request, string $section): Response
    {
        return Inertia::render('sales/index', ['section' => $section, ...$this->read->index($request, $section)]);
    }

    public function show(Request $request, string $section, int $id): Response
    {
        return Inertia::render('sales/detail', ['section' => $section, ...$this->read->show($request, $section, $id)]);
    }

    public function form(Request $request, string $section, ?int $id = null): Response
    {
        return Inertia::render('sales/form', ['section' => $section, ...$this->read->form($request, $section, $id)]);
    }

    public function store(SalesRequest $request, string $section, ?int $id = null): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        $record = match ($section) {
            'customers' => $this->sales->customer($actor, $data, $id),'registers' => $this->registers->save($actor, $data, $id),'sessions' => $this->registers->open($actor, $data),'collections' => $this->finance->collect($actor, $data),'refunds' => $this->finance->refund($actor, $data),default => abort(404)
        };

        return to_route('sales.show', ['section' => $section, 'id' => $record->id])->with('success', 'Record posted/saved successfully.');
    }

    public function action(SalesRequest $request, string $section, int $id, string $action): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        if ($section === 'sessions' && $action === 'close') {
            $this->registers->close($actor, $id, $data);
        } elseif ($section === 'sessions' && $action === 'cash') {
            $this->registers->cash($actor, $id, $data);
        } elseif ($section === 'collections' && $action === 'allocate') {
            $this->finance->allocate($actor, $id, $data);
        } elseif ($section === 'collections' && $action === 'reverse') {
            $this->finance->reverseCollection($actor, $id, $data['reason']);
        } elseif ($section === 'allocations' && $action === 'reverse') {
            $event = $this->finance->reverseAllocation($actor, $id, $data);
            $id = $this->access->record(CustomerAllocation::class, $event->allocation_id)->collection_id;
            $section = 'collections';
        } else {
            abort(404);
        }

        return to_route('sales.show', ['section' => $section, 'id' => $id])->with('success', 'Action recorded. Original history retained.');
    }

    public function postReturn(SalesRequest $request, int $id): RedirectResponse
    {
        $record = $this->returns->post($request->user(), $id, $request->validated());

        return to_route('sales.show', ['section' => 'returns', 'id' => $record->id])->with('success', 'Return credit posted. Refunds remain a separate action.');
    }

    public function print(Request $request, int $id): Response
    {
        return Inertia::render('sales/print', $this->read->print($request, $id));
    }
}
