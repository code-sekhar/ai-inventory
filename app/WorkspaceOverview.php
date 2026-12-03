<?php

namespace App;

use App\Models\CustomerCollection;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\RegisterSession;
use App\Models\SalesInvoice;
use App\Models\StockLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class WorkspaceOverview
{
    public function __construct(private CompanyContext $context, private SalesAccess $access, private ServiceRead $service, private InventoryRead $inventory) {}

    public function read(Request $request): array
    {
        $actor = $request->user();
        $company = $this->context->company;
        $can = fn (string $permission): bool => $actor->can($permission);
        $scope = fn ($query) => $this->access->scope($query, $actor);
        $start = Carbon::now($company->timezone)->startOfDay()->utc();
        $end = $start->copy()->setTimezone($company->timezone)->addDay()->utc();
        $metrics = [];
        $add = function (string $label, mixed $value, string $href, string $hint) use (&$metrics): void {
            $metrics[] = compact('label', 'value', 'href', 'hint');
        };
        if ($can('sales.reports') && $can('sales.view')) {
            $add('Sales invoiced today', SalesAccess::total($scope(SalesInvoice::query())->where('state', 'posted')->where('posted_at', '>=', $start)->where('posted_at', '<', $end), 'total'), route('sales.index', ['section' => 'reports']), 'Tax-exclusive charges before return credits; not cash collected.');
        }
        if ($can('sales.reports') && $can('collections.view')) {
            $add('Collections recorded today', SalesAccess::total($scope(CustomerCollection::query())->where('state', 'posted')->where('recorded_at', '>=', $start)->where('recorded_at', '<', $end), 'amount'), route('sales.index', ['section' => 'collections']), 'Includes advances; refunds and reversals remain separate.');
        }
        if ($can('receivables.view') && $can('sales.view')) {
            $add('Gross customer dues', SalesAccess::total($scope(SalesInvoice::query())->where('state', 'posted'), 'outstanding'), route('sales.index', ['section' => 'receivables']), 'Unpaid invoices; unallocated customer credits are separate.');
        }
        if ($can('inventory.view')) {
            $add('Low-stock product / locations', $this->inventory->balances($request->duplicate([]), null, true)->total(), route('inventory.index', ['section' => 'low-stock']), 'Active products at or below their threshold, including zero stock.');
        }
        if ($can('purchases.view')) {
            $orders = $scope(PurchaseOrder::query())->where('state', 'confirmed')->whereHas('lines', fn ($q) => $q->whereColumn('received_quantity', '<', 'quantity'));
            $add('Orders awaiting goods', $orders->count(), route('purchasing.index', ['section' => 'orders', 'status' => 'confirmed']), 'Confirmed orders with quantities still to receive.');
        }
        $jobs = null;
        if ($can('service.jobs.view')) {
            $jobs = $this->service->query($actor);
            $add($can('service.jobs.view_all') ? 'Open repairs' : 'My open repairs', (clone $jobs)->whereNotIn('status', ['Delivered', 'Cancelled'])->count(), route('service.index'), 'Only jobs within your access.');
            $add('Overdue repairs', (clone $jobs)->whereNotIn('status', ['Delivered', 'Cancelled'])->whereDate('expected_date', '<', Carbon::now($company->timezone)->toDateString())->count(), route('service.index', ['overdue' => 1]), 'Expected delivery date has passed in company time.');
            $add('Ready for collection', (clone $jobs)->where('status', 'Ready for Collection')->count(), route('service.index', ['status' => 'Ready for Collection']), 'Confirm settlement and acknowledgement before delivery.');
        }
        $setup = [];
        if ($can('company.manage') || $can('products.create')) {
            $step = function ($label, $done, $permission, $href, $help, $optional = false) use (&$setup, $can): void {
                $setup[] = ['label' => $label, 'done' => (bool) $done, 'href' => $can($permission) && ($permission !== 'products.create' || $can('products.view')) ? $href : null, 'help' => $help, 'optional' => $optional];
            };
            $step('Company profile', $company->name && $company->currency && $company->timezone, 'company.manage', route('workspace.index', ['section' => 'company']), 'Check your business name, currency and timezone. Contact details are optional.');
            $locations = $scope(StockLocation::query())->where('is_active', true)->whereHas('branch', fn ($q) => $q->where('is_active', true));
            $step('Active branch and location', (clone $locations)->exists(), 'locations.manage', route('workspace.index', ['section' => 'locations']), 'Choose where sales, receiving and repairs take place.');
            $products = Product::where('company_id', $company->id)->where('is_active', true);
            $step('Add a sellable product or service', (clone $products)->exists(), 'products.create', route('products.create'), 'A labour/service item is enough for a service-only business.');
            $stock = (clone $products)->where('type', '!=', 'service');
            if ((clone $stock)->exists()) {
                $uninitialized = (clone $stock)->whereNotExists(function ($q) use ($locations) {
                    $q->selectRaw('1')->from('stock_movements')->whereColumn('stock_movements.product_id', 'products.id')->whereColumn('stock_movements.company_id', 'products.company_id')->whereIn('stock_movements.location_id', (clone $locations)->select('id'));
                })->exists();
                $step('Initialize stock you already hold', ! $uninitialized, 'inventory.view', route('inventory.index', ['section' => 'overview']), 'Enter opening stock for initial stock on hand OR receive goods bought through a supplier. You do not need both.');
            }
            $sessions = $scope(RegisterSession::query())->where('state', 'open');
            if (! $can('registers.manage')) {
                $sessions->where('cashier_id', $actor->id);
            }
            $step('Cash register and open session', $sessions->exists(), 'registers.view', route('sales.index', ['section' => 'sessions']), 'Only needed when recording cash. Service-only or electronic-payment workflows can skip this.', true);
            $completed = ($can('sales.view') && $scope(SalesInvoice::query())->where('state', 'posted')->exists()) || ($jobs && (clone $jobs)->where('status', 'Delivered')->exists());
            $step('Complete your first sale or repair', $completed, $can('pos.use') ? 'pos.use' : 'service.jobs.view', $can('pos.use') ? route('pos.index') : route('service.index'), 'Create only real business transactions. This checklist never creates stock or charges.');
        }
        $actions = [];
        foreach ([['Open POS', 'pos.use', route('pos.index')], ['Add product / service', 'products.create', route('products.create')], ['Receive goods', 'inventory.view', route('purchasing.index', ['section' => 'receipts'])], ['Receive device', 'service.intake', route('service.create')], ['My repair jobs', 'service.jobs.view', route('service.index')], ['Register sessions', 'registers.view', route('sales.index', ['section' => 'sessions'])]] as [$label, $permission, $href]) {
            if ($can($permission) && ($permission !== 'products.create' || $can('products.view'))) {
                $actions[] = compact('label', 'href');
            }
        }

        return ['metrics' => $metrics, 'setup' => $setup, 'actions' => $actions, 'today' => Carbon::now($company->timezone)->toDateString(), 'timezone' => $company->timezone, 'currency' => $company->currency];
    }
}
