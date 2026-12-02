<?php

namespace App;

use App\Models\Customer;
use App\Models\PosCart;
use App\Models\SalesInvoice;
use App\Models\User;
use Illuminate\Support\Str;

class SalesService
{
    public function __construct(private SalesAccess $access, private SalesCalculator $calculator, private InventoryService $inventory, private SalesFinanceService $finance) {}

    public function customer(User $actor, array $data, ?int $id = null): Customer
    {
        return $this->access->change($actor, $id ? 'customers.manage' : 'customers.create', function () use ($actor, $data, $id) {
            $record = $id ? $this->access->record(Customer::class, $id) : new Customer(['company_id' => $this->access->context->id()]);
            if (Customer::where('company_id', $this->access->context->id())->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                SalesAccess::fail('Customer code already used.', 'code');
            }$record->fill($data)->save();
            $this->access->audit($actor, 'customer.saved', $record);

            return $record;
        });
    }

    public function cart(User $actor, array $data, ?int $id = null): PosCart
    {
        return $this->access->change($actor, 'pos.use', function () use ($actor, $data, $id) {
            $calculated = $this->calculator->calculate($actor, $data);
            $location = $calculated['location'];
            $save = function ($identity) use ($actor, $data, $id, $location) {
                $cart = $id ? $this->access->record(PosCart::class, $id) : new PosCart($identity);
                if ($id) {
                    $this->access->cartOwner($actor, $cart);
                    if ($cart->state !== 'held' || $cart->version !== (int) $data['version']) {
                        SalesAccess::fail('This cart changed or was checked out. Reload it.', 'version');
                    }
                }$cart->fill(['branch_id' => $location->branch_id, 'location_id' => $location->id, 'owner_id' => $id ? $cart->owner_id : $actor->id, 'name' => $data['name'], 'state' => 'held', 'version' => $id ? $cart->version + 1 : 1, 'payload' => collect($data)->only(['location_id', 'customer_id', 'order_discount', 'notes', 'lines'])->all()])->save();
                $this->access->audit($actor, 'cart.held', $cart);

                return $cart;
            };

            return $id ? $save([]) : $this->access->memo(PosCart::class, $actor, $data, $save);
        });
    }

    public function checkout(User $actor, array $data): SalesInvoice
    {
        return $this->access->change($actor, 'sales.post', function () use ($actor, $data) {
            $this->access->allow($actor, 'pos.use');

            return $this->access->memo(SalesInvoice::class, $actor, $data, function ($identity) use ($actor, $data) {
                $calculated = $this->calculator->calculate($actor, $data);
                $location = $calculated['location'];
                if (isset($data['expected_total']) && ! InventoryDecimal::of($data['expected_total'])->isEqualTo($calculated['total'])) {
                    SalesAccess::fail('Totals changed. Review the server quote again.', 'expected_total');
                }$customer = null;
                if ($data['customer_id'] ?? null) {
                    $customer = $this->access->record(Customer::class, (int) $data['customer_id']);
                    if (! $customer->is_active) {
                        SalesAccess::fail('Choose an active customer.', 'customer_id');
                    }
                }$paid = SalesAccess::sum(array_column($data['payments'] ?? [], 'amount'));
                if (InventoryDecimal::of($paid)->isGreaterThan($calculated['total'])) {
                    SalesAccess::fail('Applied payments exceed the invoice total. Put cash change in tendered cash, not applied amount.', 'payments');
                }if (InventoryDecimal::of($paid)->isLessThan($calculated['total'])) {
                    if (! $customer) {
                        SalesAccess::fail('Choose a named customer for partial-payment or credit sales.', 'customer_id');
                    }$this->access->allow($actor, 'sales.credit');
                }$cart = null;
                if ($data['cart_id'] ?? null) {
                    $cart = $this->access->record(PosCart::class, (int) $data['cart_id']);
                    $this->access->cartOwner($actor, $cart);
                    if ($cart->state !== 'held' || $cart->version !== (int) ($data['cart_version'] ?? 0)) {
                        SalesAccess::fail('Held cart changed or was already checked out.', 'cart_id');
                    }
                }
                $branch = $location->branch;
                $company = $this->access->context->company;
                $sale = SalesInvoice::create([...$identity, 'branch_id' => $branch->id, 'location_id' => $location->id, 'customer_id' => $customer?->id, 'cart_id' => $cart?->id, 'reference' => 'SAL-'.Str::upper((string) Str::ulid()), 'currency' => $company->currency, 'state' => 'draft', 'company_snapshot' => $company->only(['name', 'email', 'phone', 'address', 'currency']), 'branch_snapshot' => $branch->only(['name', 'code', 'address', 'phone']), 'customer_snapshot' => $customer?->only(['code', 'name', 'phone', 'email', 'address']), 'location_name' => $location->name, 'notes' => $data['notes'] ?? null, 'gross' => $calculated['gross'], 'line_discount' => $calculated['line_discount'], 'order_discount' => $calculated['order_discount'], 'total' => $calculated['total'], 'collected_amount' => '0.00', 'credited_amount' => '0.00', 'outstanding' => $calculated['total'], ...$this->access->actor($actor)]);
                foreach ($calculated['lines'] as $line) {
                    $sale->lines()->create(['company_id' => $sale->company_id, ...$line, 'returned_credit' => '0.00', 'returned_quantity' => '0.000000', 'restocked_quantity' => '0.000000', 'issue_value' => '0.00000000', 'restocked_value' => '0.00000000']);
                }
                $this->inventory->saleIssue($actor, $sale);
                $sale = $sale->fresh();
                $payments = $this->finance->checkoutPayments($actor, $sale, $data['payments'] ?? []);
                $sale = $sale->fresh();
                $sale = $this->finalizeSnapshot($actor, $sale, $payments);
                if ($cart) {
                    $cart->update(['state' => 'checked_out', 'version' => $cart->version + 1]);
                }$this->access->audit($actor, 'invoice.posted', $sale);

                return $sale->fresh();
            });
        });
    }

    public function finalizeSnapshot(User $actor, SalesInvoice $sale, array $payments): SalesInvoice
    {
        $this->access->allow($actor, $sale->service_job_id ? 'service.invoice' : 'sales.post', $sale->branch_id, true);
        if ($sale->company_id !== $this->access->context->id() || $sale->state !== 'draft') {
            SalesAccess::fail('Only an authorized draft invoice can be finalized.');
        }
        $publicLines = $sale->lines()->orderBy('position')->get()->map(function ($line) {
            $dto = $line->only(['name', 'sku', 'unit_code', 'quantity', 'unit_price', 'gross', 'line_discount', 'order_discount', 'net']);
            $dto['serials'] = array_column($line->serials, 'number');

            return $dto;
        })->all();
        $snapshot = ['reference' => $sale->reference, 'date' => now()->toIso8601String(), 'company' => $sale->company_snapshot, 'branch' => $sale->branch_snapshot, 'customer' => $sale->customer_snapshot, 'seller' => $sale->actor_name, 'currency' => $sale->currency, 'items' => $publicLines, 'gross' => $sale->gross, 'line_discount' => $sale->line_discount, 'order_discount' => $sale->order_discount, 'total' => $sale->total, 'payments' => $payments, 'balance_at_issue' => $sale->outstanding, 'notes' => $sale->notes];
        $sale->update(['state' => 'posted', 'posted_at' => now(), 'print_snapshot' => $snapshot]);

        return $sale->fresh();
    }
}
