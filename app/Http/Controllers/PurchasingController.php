<?php

namespace App\Http\Controllers;

use App\CompanyContext;
use App\Http\Requests\PurchasingRequest;
use App\InventoryDecimal;
use App\InventoryRead;
use App\InventoryService;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\PurchasingRead;
use App\PurchasingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchasingController extends Controller
{
    public function __construct(private CompanyContext $context, private PurchasingService $service, private PurchasingRead $read, private InventoryService $inventory, private InventoryRead $stock) {}

    public function index(Request $request, string $section): Response
    {
        return Inertia::render('purchasing/index', ['section' => $section, ...$this->read->list($request, $section)]);
    }

    private function createAccess(Request $request, string $section, bool $editing = false): void
    {
        $permission = match ($section) {
            'suppliers' => 'suppliers.manage','orders' => $editing ? 'purchases.update' : 'purchases.create','receipts' => 'receipts.create','bills' => 'supplier-bills.create','payments' => 'supplier-payments.create',default => abort(404)
        };
        $this->service->access($request->user(), $permission);
        $this->service->access($request->user(), $this->read->permission($section));
        if (in_array($section, ['receipts', 'bills'], true)) {
            $this->service->costs($request->user());
        }
        if ($section === 'orders') {
            abort_unless($request->user()->can('products.view_cost'), 403);
        }
    }

    public function form(Request $request, string $section, ?int $id = null): Response
    {
        $this->createAccess($request, $section, $id !== null);
        $actor = $request->user();
        $record = null;
        if ($id) {
            abort_unless(in_array($section, ['suppliers', 'orders', 'bills'], true), 404);
            $model = $this->service->record(match ($section) {
                'suppliers' => Supplier::class,'orders' => PurchaseOrder::class,'bills' => SupplierBill::class
            }, $id);
            if ($section === 'orders') {
                Gate::authorize('view', $model);
                if ($model->state !== 'draft') {
                    PurchasingService::fail('Only draft orders are editable.');
                }
            }
            if ($section === 'bills') {
                $this->service->access($actor, 'supplier-bills.view', $model->branch_id);
                if ($model->state !== 'draft') {
                    PurchasingService::fail('Only draft bills can be edited.');
                }
                $record = [...$this->read->bill($model, $actor, true), 'edit_token' => $this->service->billEditToken($model)];
            } else {
                $record = $section === 'suppliers' ? $this->read->supplier($model) : $this->read->order($model, $actor, true);
            }
        }
        $options = [];
        if (in_array($section, ['orders', 'payments'], true)) {
            $options['suppliers'] = Supplier::where('company_id', $this->context->id())->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
            $options['branches'] = $this->context->branches($actor)->where('is_active', true)->when($this->context->branch, fn ($q) => $q->whereKey($this->context->branch->id))->get(['id', 'name']);
        }
        if ($section === 'orders') {
            $options['locations'] = $this->stock->locations($actor)->where('is_active', true)->whereHas('branch', fn ($q) => $q->where('is_active', true))->get(['id', 'name', 'branch_id']);
            $options['products'] = Product::where('company_id', $this->context->id())->where('is_active', true)->where('type', '!=', 'service')->orderBy('name')->get(['id', 'name', 'sku', 'type']);
        }
        if (in_array($section, ['receipts', 'bills'], true)) {
            $this->service->access($actor, 'purchases.view');
            $options['orders'] = $this->read->query($actor, 'orders')->whereIn('state', $section === 'receipts' ? ['confirmed'] : ['confirmed', 'closed'])->latest('id')->get(['id', 'reference', 'supplier_name']);
            $orderId = (int) $request->query('purchase_order_id', $section === 'bills' && $record ? $record['purchase_order_id'] : null);
            if ($orderId) {
                $order = $this->service->record(PurchaseOrder::class, $orderId);
                Gate::authorize('view', $order);
                $this->service->access($actor, 'purchases.view', $order->branch_id);
                $options['order'] = $this->read->order($order, $actor, true);
                if ($section === 'bills' && $record && $record['purchase_order_id'] !== $orderId) {
                    $record['lines'] = [];
                }
                if ($section === 'bills') {
                    $options['portions'] = $this->read->portions($actor, $orderId);
                }
            }
        }

        return Inertia::render('purchasing/form', ['section' => $section, 'record' => $record, 'options' => $options, 'today' => now($this->context->company->timezone)->toDateString()]);
    }

    public function save(PurchasingRequest $request, string $section, ?int $id = null): RedirectResponse
    {
        $this->createAccess($request, $section, $id !== null);
        $actor = $request->user();
        $data = $request->validated();
        $record = match ($section) {
            'suppliers' => $this->service->saveSupplier($actor, $data, $id),'orders' => $this->service->order($actor, $data, $id),'receipts' => $this->service->receipt($actor, (int) $data['purchase_order_id'], $data),'bills' => $this->service->bill($actor, $data, $id),'payments' => $this->service->payment($actor, $data),default => abort(404)
        };

        return to_route('purchasing.show', ['section' => $section, 'id' => $record->id])->with('success', $section === 'suppliers' ? 'Supplier saved.' : 'Draft saved. Review before posting or confirming.');
    }

    public function show(Request $request, string $section, int $id): Response
    {
        $actor = $request->user();
        $this->service->access($actor, $this->read->permission($section));
        $related = [];
        if ($section === 'suppliers') {
            $supplier = $this->service->record(Supplier::class, $id);
            $record = $this->read->supplier($supplier);
            if ($actor->can('purchases.view')) {
                $related['orders'] = $this->read->query($actor, 'orders')->where('supplier_id', $id)->with('lines')->latest('id')->limit(15)->get()->map(fn ($o) => $this->read->order($o, $actor));
            }
            if ($actor->can('payables.view') && $actor->can('supplier-bills.view') && $actor->can('supplier-payments.view')) {
                $related['statement'] = $this->read->statement($actor, $supplier);
            }
        } elseif ($section === 'orders') {
            $order = $this->service->record(PurchaseOrder::class, $id);
            Gate::authorize('view', $order);
            $this->service->access($actor, 'purchases.view', $order->branch_id);
            $record = $this->read->order($order, $actor, true);
            if ($actor->can('inventory.view')) {
                $related['receipts'] = $this->read->query($actor, 'receipts')->where('purchase_order_id', $id)->latest('id')->limit(15)->get()->map(fn ($d) => $this->stock->document($d, $actor));
            }
            if ($actor->can('supplier-bills.view')) {
                $related['bills'] = $this->read->query($actor, 'bills')->where('purchase_order_id', $id)->latest('id')->limit(15)->get()->map(fn ($b) => $this->read->bill($b, $actor));
            }
        } elseif ($section === 'receipts') {
            $doc = $this->service->record(StockDocument::class, $id);
            abort_unless($doc->kind === 'purchase', 404);
            Gate::authorize('view', $doc);
            $record = $this->stock->document($doc, $actor, true);
            $record['purchase_order_id'] = $doc->purchase_order_id;
        } elseif ($section === 'bills') {
            $record = $this->read->bill($this->service->record(SupplierBill::class, $id), $actor, true);
        } elseif ($section === 'payments') {
            $payment = $this->service->record(SupplierPayment::class, $id);
            $record = $this->read->payment($payment, $actor, true);
            if ($actor->can('supplier-bills.view') && $actor->can('supplier-allocations.create') && $payment->state === 'posted') {
                $related['bills'] = $this->read->query($actor, 'bills')->where('supplier_id', $payment->supplier_id)->where('branch_id', $payment->branch_id)->where('state', 'posted')->get()->map(fn ($b) => $this->read->bill($b, $actor))->filter(fn ($b) => InventoryDecimal::of($b['outstanding'])->isPositive())->values();
            }
        } else {
            abort(404);
        }

        return Inertia::render('purchasing/detail', ['section' => $section, 'record' => $record, 'related' => $related]);
    }

    public function action(PurchasingRequest $request, string $section, int $id, string $action): RedirectResponse
    {
        $actor = $request->user();
        $reason = $request->validated('reason');
        if ($section === 'orders' && in_array($action, ['confirm', 'close', 'cancel'], true)) {
            $this->service->orderAction($actor, $id, $action, $reason);
        } elseif ($section === 'receipts' && in_array($action, ['post', 'reverse'], true)) {
            abort_unless($this->service->record(StockDocument::class, $id)->kind === 'purchase', 404);
            if ($action === 'post') {
                $this->inventory->post($actor, $id);
            } else {
                $this->inventory->reverse($actor, $id, $reason, $request->validated('request_key'));
            }
        } elseif ($section === 'bills' && in_array($action, ['post', 'void'], true)) {
            $this->service->billAction($actor, $id, $action, $reason);
        } elseif ($section === 'payments' && in_array($action, ['post', 'void'], true)) {
            $this->service->paymentAction($actor, $id, $action, $reason);
        } elseif ($section === 'payments' && $action === 'allocate') {
            $this->service->allocate($actor, $id, $request->validated());
        } elseif ($section === 'allocations' && $action === 'reverse') {
            $allocation = $this->service->reverseAllocation($actor, $id, $reason);

            return to_route('purchasing.show', ['section' => 'payments', 'id' => $allocation->supplier_payment_id])->with('success', 'Allocation reversed.');
        } else {
            abort(404);
        }

        return to_route('purchasing.show', ['section' => $section, 'id' => $id])->with('success', ucfirst($action).' completed. History preserved.');
    }
}
