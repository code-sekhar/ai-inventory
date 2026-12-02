<?php

namespace App;

use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\Membership;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\SalesInvoice;
use App\Models\SalesLine;
use App\Models\SalesReturn;
use App\Models\ServiceConsumption;
use App\Models\ServicePartReturn;
use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private CompanyContext $context, private FoundationService $foundation) {}

    public function valuation(User $user): bool
    {
        return $user->can('products.view_cost') && $user->can('inventory.view_valuation');
    }

    public function operation(User $actor, string $kind): void
    {
        abort_unless($actor->can('inventory.view') && $actor->can('products.view') && $actor->can($kind === 'purchase' ? 'receipts.create' : ($kind === 'opening' ? 'inventory.opening.create' : 'inventory.adjust')), 403);
        abort_unless($kind === 'negative' || $this->valuation($actor), 403);
    }

    public function location(User $actor, int $id, bool $posting = false): StockLocation
    {
        $location = StockLocation::with('branch')->where('company_id', $this->context->id())->findOrFail($id);
        abort_unless($this->context->canAccessBranch($actor, $location->branch_id), 403);
        if ($posting && $this->context->branch && $this->context->branch->id !== $location->branch_id) {
            throw ValidationException::withMessages(['location_id' => 'Select the document branch in the header before posting or reversing stock.']);
        }
        if ($posting && (! $location->is_active || ! $location->branch->is_active)) {
            throw ValidationException::withMessages(['location_id' => 'Activate the branch and location before posting or reversing stock.']);
        }

        return $location;
    }

    private function transaction(User $actor, Closure $callback, bool $exclusive = false): mixed
    {
        return DB::transaction(function () use ($actor, $callback, $exclusive) {
            $company = Company::whereKey($this->context->id());
            ($exclusive ? $company->lockForUpdate() : $company->sharedLock())->firstOrFail();
            abort_unless(Membership::where('company_id', $this->context->id())->where('user_id', $actor->id)->exists(), 403);
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $callback();
        }, 3);
    }

    public function draft(User $actor, array $data): StockDocument
    {
        $data['request_key'] = mb_strtolower($data['request_key']);
        $permission = $data['kind'] === 'purchase' ? 'receipts.create' : ($data['kind'] === 'opening' ? 'inventory.opening.create' : 'inventory.adjust');

        return $this->foundation->change($actor, $permission, function () use ($actor, $data) {
            $this->operation($actor, $data['kind']);
            $location = $this->location($actor, (int) $data['location_id'], true);
            $canonical = ['kind' => $data['kind'], 'location_id' => $location->id, 'effective_date' => $data['effective_date'], 'reason' => trim($data['reason']), 'lines' => []];
            foreach ($data['lines'] as $line) {
                $product = Product::with('unit')->where('company_id', $this->context->id())->findOrFail($line['product_id']);
                $line = [
                    'product_id' => $product->id, 'quantity' => InventoryDecimal::quantity($line['quantity']),
                    ...isset($line['purchase_order_line_id']) ? ['purchase_order_line_id' => (int) $line['purchase_order_line_id']] : [],
                    'unit_cost' => isset($line['unit_cost']) ? InventoryDecimal::value($line['unit_cost']) : null,
                    'serials' => collect($line['serials'])->map(fn (array $serial): array => ['number' => mb_strtoupper(trim($serial['number'])), ...isset($serial['cost']) ? ['cost' => InventoryDecimal::value($serial['cost'])] : []])->sortBy('number')->values()->all(),
                    'restore_reversed_serials' => (bool) ($line['restore_reversed_serials'] ?? false),
                ];
                $this->validateLine($actor, $product, $line, $data['kind']);
                $canonical['lines'][] = $line;
            }
            usort($canonical['lines'], fn (array $a, array $b): int => $a['product_id'] <=> $b['product_id']);
            if (isset($data['purchase_order_id'])) {
                $canonical['purchase_order_id'] = $data['purchase_order_id'];
            }
            $hash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
            $existing = StockDocument::where('company_id', $this->context->id())->where('request_key', $data['request_key'])->first();
            if ($existing) {
                if ($existing->payload_hash !== $hash) {
                    throw ValidationException::withMessages(['request_key' => 'This request key belongs to different document input. Start a new document.']);
                }

                return $existing;
            }
            $document = StockDocument::create([
                'company_id' => $this->context->id(), 'branch_id' => $location->branch_id, 'location_id' => $location->id,
                ...isset($data['purchase_order_id']) ? ['purchase_order_id' => $data['purchase_order_id']] : [],
                'kind' => $data['kind'], 'state' => 'draft', 'reference' => 'INV-'.Str::upper((string) Str::ulid()),
                'request_key' => $data['request_key'], 'payload_hash' => $hash, 'effective_date' => $data['effective_date'],
                'reason' => trim($data['reason']), 'actor_id' => $actor->id, 'actor_name' => $actor->name,
            ]);
            foreach ($canonical['lines'] as $line) {
                $product = Product::findOrFail($line['product_id']);
                $document->lines()->create([...$line, 'company_id' => $document->company_id, 'unit_id' => $product->unit_id, 'product_type' => $product->type]);
            }
            $this->audit($actor, 'inventory.drafted', $document);

            return $document;
        });
    }

    public function purchaseReceipt(User $actor, array $data): StockDocument
    {
        $data['kind'] = 'purchase';

        return $this->draft($actor, $data);
    }

    public function saleIssue(User $actor, SalesInvoice $sale): ?StockDocument
    {
        return $this->salesDocument($actor, $sale, false);
    }

    public function saleReturn(User $actor, SalesReturn $return): ?StockDocument
    {
        return $this->salesDocument($actor, $return, true);
    }

    private function salesDocument(User $actor, Model $source, bool $return): ?StockDocument
    {
        return $this->foundation->change($actor, $return ? 'returns.post' : 'sales.post', function () use ($actor, $source, $return) {
            abort_unless($source->company_id === $this->context->id() && $source->state === 'draft', 403);
            $sale = $return ? SalesInvoice::where('company_id', $source->company_id)->findOrFail($source->sale_id) : $source;
            $this->location($actor, $sale->location_id, true);
            $lines = [];
            foreach ($source->lines()->orderBy('id')->get() as $input) {
                $original = $return ? SalesLine::where('company_id', $source->company_id)->findOrFail($input->sale_line_id) : $input;
                if ($original->product_type === 'service' || ($return && $input->disposition !== 'restock')) {
                    continue;
                }
                $lines[] = ['company_id' => $source->company_id, 'product_id' => $original->product_id, 'unit_id' => $original->unit_id, 'product_type' => $original->product_type, 'quantity' => $input->quantity, 'unit_cost' => null, 'serials' => $original->product_type === 'serial' ? $input->serials : [], 'restore_reversed_serials' => false, ...$return ? ['sales_return_line_id' => $input->id, 'return_value' => $input->restock_value] : ['sale_line_id' => $input->id]];
            }
            if (! $lines) {
                return null;
            }
            $document = StockDocument::create(['company_id' => $source->company_id, 'branch_id' => $source->branch_id, 'location_id' => $sale->location_id, 'kind' => $return ? 'sale_return' : 'sale', 'state' => 'draft', 'reference' => 'STK-'.Str::upper((string) Str::ulid()), 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', json_encode($lines, JSON_THROW_ON_ERROR)), 'effective_date' => now($this->context->company->timezone)->toDateString(), 'reason' => $return ? $source->reason : 'Posted sale '.$sale->reference, 'actor_id' => $actor->id, 'actor_name' => $actor->name, ...$return ? ['sales_return_id' => $source->id] : ['sale_id' => $source->id]]);
            foreach ($lines as $line) {
                $document->lines()->create($line);
            }

            return $this->post($actor, $document->id);
        });
    }

    private function validateLine(User $actor, Product $product, array $line, string $kind): void
    {
        if (! $product->is_active || $product->type === 'service') {
            throw ValidationException::withMessages(['lines' => 'Stock documents require active stock or serial-tracked products. Non-stock services cannot move stock.']);
        }
        if (! InventoryDecimal::of($line['quantity'])->isPositive()) {
            throw ValidationException::withMessages(['lines' => 'Every line must have a quantity greater than zero.']);
        }
        try {
            InventoryDecimal::of($line['quantity'])->toScale($product->type === 'serial' ? 0 : $product->unit->quantity_precision);
        } catch (RoundingNecessaryException) {
            throw ValidationException::withMessages(['lines' => 'Quantity exceeds the base unit precision; serial quantities must be whole units.']);
        }
        if ($line['restore_reversed_serials'] ?? false) {
            abort_unless($actor->can($kind === 'purchase' ? 'receipts.reverse' : 'inventory.reverse'), 403);
            if (! in_array($kind, ['positive', 'purchase'], true) || $product->type !== 'serial') {
                throw ValidationException::withMessages(['lines' => 'Reversed-serial correction requires an incoming serialized document.']);
            }
        }
        $serials = $line['serials'];
        if ($product->type === 'serial') {
            if (! InventoryDecimal::of($line['quantity'])->isEqualTo(count($serials))) {
                throw ValidationException::withMessages(['lines' => 'Serial count must match the whole-unit quantity.']);
            }
            if (count(array_unique(array_column($serials, 'number'))) !== count($serials)) {
                throw ValidationException::withMessages(['lines' => 'Duplicate serial numbers within a product line are not allowed.']);
            }
            foreach ($serials as $serial) {
                if (! in_array($kind, ['negative', 'sale', 'service_issue'], true) && ! isset($serial['cost'])) {
                    throw ValidationException::withMessages(['lines' => 'Enter the actual receipt cost for every serial.']);
                }
            }
        } elseif ($serials !== []) {
            throw ValidationException::withMessages(['lines' => 'Ordinary stock lines cannot contain serial numbers.']);
        } elseif (! in_array($kind, ['negative', 'sale', 'service_issue', 'sale_return', 'service_return'], true) && ! isset($line['unit_cost'])) {
            throw ValidationException::withMessages(['lines' => 'Enter an actual unit cost for every incoming stock line.']);
        }
    }

    private function lockedProducts(StockDocument $document): mixed
    {
        return Product::with('unit')->where('company_id', $document->company_id)->whereIn('id', $document->lines->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function balance(StockDocument $document, int $productId): InventoryBalance
    {
        return InventoryBalance::firstOrCreate(['company_id' => $document->company_id, 'product_id' => $productId, 'location_id' => $document->location_id], ['branch_id' => $document->branch_id, 'quantity' => '0.000000', 'value' => '0.00000000'])
            ->newQuery()->where('company_id', $document->company_id)->where('product_id', $productId)->where('location_id', $document->location_id)->lockForUpdate()->firstOrFail();
    }

    public function post(User $actor, int $id): StockDocument
    {
        return $this->transaction($actor, function () use ($actor, $id) {
            $candidate = StockDocument::where('company_id', $this->context->id())->findOrFail($id);
            app(PurchaseReceiptWorkflow::class)->lock($candidate);
            app(SalesStockWorkflow::class)->lock($candidate);
            app(ServiceStockWorkflow::class)->lock($candidate);
            $document = StockDocument::where('company_id', $this->context->id())->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('post', $document);
            if ($document->state === 'posted') {
                return $document;
            }
            $this->location($actor, $document->location_id, true);
            $document->load(['lines' => fn ($query) => $query->orderBy('product_id')]);
            app(PurchaseReceiptWorkflow::class)->validate($actor, $document);
            app(SalesStockWorkflow::class)->validate($actor, $document);
            app(ServiceStockWorkflow::class)->validate($actor, $document);
            $products = $this->lockedProducts($document);
            foreach ($document->lines as $line) {
                $product = $products[$line->product_id];
                if ($product->type !== $line->product_type || $product->unit_id !== $line->unit_id) {
                    throw ValidationException::withMessages(['lines' => 'A product type or base unit changed after drafting. Create a new draft.']);
                }
                $this->validateLine($actor, $product, $line->toArray(), $document->kind);
                if ($document->kind === 'opening' && StockMovement::where('company_id', $document->company_id)->where('product_id', $product->id)->where('location_id', $document->location_id)->exists()) {
                    throw ValidationException::withMessages(['lines' => 'Opening stock is allowed only before the first posted movement. Use an adjustment for later corrections.']);
                }
                $balance = $this->balance($document, $product->id);
                $negative = in_array($document->kind, ['negative', 'sale', 'service_issue'], true);
                if ($negative && InventoryDecimal::of((string) $balance->quantity)->isLessThan($line->quantity)) {
                    throw ValidationException::withMessages(['lines' => 'Insufficient stock for this inventory issue.']);
                }
                if ($negative) {
                    app(ReservationGuard::class)->reduction($document->company_id, $product->id, $document->location_id, (string) InventoryDecimal::of((string) $balance->quantity)->minus($line->quantity));
                }
                $line->before_quantity = InventoryDecimal::quantity((string) $balance->quantity);
                $line->before_value = InventoryDecimal::value((string) $balance->value);
                $line->previous_line_id = $balance->last_line_id;
                if ($product->type === 'serial') {
                    foreach ($line->serials as $entry) {
                        $serial = ProductSerial::where('company_id', $document->company_id)->where('product_id', $product->id)->where('number', $entry['number'])->lockForUpdate()->first();
                        $before = $serial?->only(['state', 'receipt_cost', 'receipt_reversed', 'last_line_id', 'location_id', 'branch_id']);
                        if ($negative) {
                            if (! $serial || $serial->state !== 'in_stock' || $serial->location_id !== $document->location_id) {
                                throw ValidationException::withMessages(['lines' => 'Each selected serial must be in stock at this location.']);
                            }
                            app(ReservationGuard::class)->reduction($document->company_id, $product->id, $document->location_id, (string) InventoryDecimal::of((string) $balance->quantity)->minus('1'), [$serial->id]);
                            $cost = (string) $serial->receipt_cost;
                        } else {
                            if (in_array($document->kind, ['sale_return', 'service_return'], true)) {
                                if (! $serial || $serial->state !== ($document->kind === 'service_return' ? 'service_used' : 'sold') || $serial->location_id !== $document->location_id) {
                                    throw ValidationException::withMessages(['lines' => 'The originally sold serial is not eligible for restock.']);
                                }
                            } elseif ($serial && (! $line->restore_reversed_serials || $serial->state !== 'adjusted_out' || ! $serial->receipt_reversed || $serial->last_line_id !== null || $serial->location_id !== $document->location_id)) {
                                throw ValidationException::withMessages(['lines' => 'A serial identity already exists. Reverse its issue or explicitly correct a fully reversed receipt at the same location.']);
                            }
                            $cost = $entry['cost'];
                            $serial ??= new ProductSerial(['company_id' => $document->company_id, 'product_id' => $product->id, 'number' => $entry['number']]);
                            $serial->fill(['branch_id' => $document->branch_id, 'location_id' => $document->location_id, 'receipt_cost' => $cost, 'receipt_reversed' => false]);
                        }
                        $serial->state = $negative ? ($document->kind === 'sale' ? 'sold' : ($document->kind === 'service_issue' ? 'service_used' : 'adjusted_out')) : 'in_stock';
                        $serial->last_line_id = $line->id;
                        $serial->save();
                        $this->movement($actor, $document, $line, $balance, $negative ? '-1' : '1', $negative ? (string) InventoryDecimal::of($cost)->negated() : $cost, $serial->id, $before);
                    }
                } else {
                    $value = $negative ? InventoryDecimal::issueValue((string) $balance->value, (string) $balance->quantity, $line->quantity) : (in_array($document->kind, ['sale_return', 'service_return'], true) ? $line->return_value : InventoryDecimal::value((string) InventoryDecimal::of($line->quantity)->multipliedBy($line->unit_cost)));
                    $this->movement($actor, $document, $line, $balance, $negative ? (string) InventoryDecimal::of($line->quantity)->negated() : $line->quantity, $negative ? (string) InventoryDecimal::of($value)->negated() : $value);
                }
                if (InventoryDecimal::of((string) $balance->quantity)->isZero() && ! InventoryDecimal::of((string) $balance->value)->isZero()) {
                    throw ValidationException::withMessages(['lines' => 'Stock history does not reconcile. Contact an administrator before posting.']);
                }
                $line->after_quantity = $balance->quantity;
                $line->after_value = $balance->value;
                $line->value_change = InventoryDecimal::value((string) InventoryDecimal::of((string) $balance->value)->minus($line->before_value));
                $line->save();
                $balance->last_line_id = $line->id;
                $balance->save();
            }
            $document->update(['state' => 'posted', 'posted_at' => now(), 'posted_by_id' => $actor->id, 'posted_by_name' => $actor->name]);
            app(PurchaseReceiptWorkflow::class)->posted($document);
            app(SalesStockWorkflow::class)->posted($document);
            app(ServiceStockWorkflow::class)->posted($document);
            $this->audit($actor, 'inventory.posted', $document);

            return $document;
        }, StockDocument::where('company_id', $this->context->id())->whereKey($id)->whereIn('kind', ['purchase', 'sale', 'sale_return', 'service_issue', 'service_return'])->exists());
    }

    public function serviceMovement(User $actor, ServiceConsumption|ServicePartReturn $source): StockDocument
    {
        $return = $source instanceof ServicePartReturn;
        $consumption = $return ? ServiceConsumption::where('company_id', $this->context->id())->findOrFail($source->consumption_id) : $source;
        $job = app(ServiceAccess::class)->job($actor, $source->job_id, $return ? 'service.parts.return' : 'service.parts.consume', true);
        $product = Product::where('company_id', $job->company_id)->findOrFail($consumption->product_id);
        $document = StockDocument::create(['company_id' => $job->company_id, 'branch_id' => $job->branch_id, 'location_id' => $consumption->location_id, 'kind' => $return ? 'service_return' : 'service_issue', 'state' => 'draft', 'reference' => 'SVC-'.Str::upper((string) Str::ulid()), 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', ($return ? 'return:' : 'issue:').$source->id), 'effective_date' => now($this->context->company->timezone)->toDateString(), 'reason' => $return ? $source->reason : 'Job parts consumption '.$job->reference, 'actor_id' => $actor->id, 'actor_name' => $actor->name, ...($return ? ['service_part_return_id' => $source->id] : ['service_consumption_id' => $source->id])]);
        $document->lines()->create(['company_id' => $job->company_id, 'product_id' => $product->id, 'unit_id' => $product->unit_id, 'product_type' => $product->type, 'quantity' => $source->quantity, 'unit_cost' => null, 'serials' => $source->serials, 'return_value' => $return ? $source->value : null]);

        return $this->post($actor, $document->id);
    }

    private function movement(User $actor, StockDocument $document, StockDocumentLine $line, InventoryBalance $balance, string $quantity, string $value, ?int $serialId = null, ?array $previousSerial = null, ?int $reverses = null): void
    {
        $balance->quantity = InventoryDecimal::quantity((string) InventoryDecimal::of((string) $balance->quantity)->plus($quantity));
        $balance->value = InventoryDecimal::value((string) InventoryDecimal::of((string) $balance->value)->plus($value));
        InventoryDecimal::bounds($balance->quantity, $balance->value);
        StockMovement::create([
            'company_id' => $document->company_id, 'branch_id' => $document->branch_id, 'location_id' => $document->location_id,
            'product_id' => $line->product_id, 'document_id' => $document->id, 'line_id' => $line->id, 'serial_id' => $serialId,
            'quantity_delta' => InventoryDecimal::quantity($quantity), 'value_delta' => InventoryDecimal::value($value),
            'resulting_quantity' => $balance->quantity, 'resulting_value' => $balance->value, 'previous_serial' => $previousSerial,
            'actor_id' => $actor->id, 'actor_name' => $actor->name, 'reverses_entry_id' => $reverses,
        ]);
    }

    public function reverse(User $actor, int $id, string $reason, string $requestKey): StockDocument
    {
        $requestKey = mb_strtolower($requestKey);

        return $this->transaction($actor, function () use ($actor, $id, $reason, $requestKey) {
            $candidate = StockDocument::where('company_id', $this->context->id())->findOrFail($id);
            app(PurchaseReceiptWorkflow::class)->lock($candidate);
            app(SalesStockWorkflow::class)->lock($candidate);
            app(ServiceStockWorkflow::class)->lock($candidate);
            $original = StockDocument::where('company_id', $this->context->id())->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('reverse', $original);
            $hash = hash('sha256', json_encode([$id, trim($reason)], JSON_THROW_ON_ERROR));
            $existing = StockDocument::where('company_id', $original->company_id)->where('request_key', $requestKey)->first();
            if ($existing) {
                if ($existing->reversal_of_id === $id && $existing->payload_hash === $hash) {
                    return $existing;
                }
                throw ValidationException::withMessages(['request_key' => 'This request key belongs to a different document.']);
            }
            if ($original->state !== 'posted' || $original->reversed_at || in_array($original->kind, ['reversal', 'sale', 'sale_return', 'service_issue', 'service_return'], true)) {
                throw ValidationException::withMessages(['action' => 'Only an unreversed posted original document can be reversed.']);
            }
            $this->location($actor, $original->location_id, true);
            $original->load(['lines' => fn ($query) => $query->orderBy('product_id')]);
            app(PurchaseReceiptWorkflow::class)->validate($actor, $original, true);
            $products = $this->lockedProducts($original);
            $balances = [];
            foreach ($original->lines as $line) {
                if (! $products[$line->product_id]->is_active) {
                    throw ValidationException::withMessages(['action' => 'Activate affected products before reversing stock.']);
                }
                $balance = $this->balance($original, $line->product_id);
                if ($balance->last_line_id !== $line->id) {
                    throw ValidationException::withMessages(['action' => 'Later dependent movements exist. Reverse those later documents first.']);
                }
                foreach (StockMovement::where('line_id', $line->id)->whereNotNull('serial_id')->get() as $entry) {
                    $serial = ProductSerial::whereKey($entry->serial_id)->lockForUpdate()->firstOrFail();
                    if ($serial->last_line_id !== $line->id) {
                        throw ValidationException::withMessages(['action' => 'Later serial movements exist. Reverse those later documents first.']);
                    }
                }
                app(ReservationGuard::class)->reduction($original->company_id, $line->product_id, $original->location_id, $line->before_quantity, StockMovement::where('line_id', $line->id)->where('quantity_delta', '>', '0')->whereNotNull('serial_id')->pluck('serial_id')->all());
                $balances[$line->product_id] = $balance;
            }
            $reversal = StockDocument::create([
                'company_id' => $original->company_id, 'branch_id' => $original->branch_id, 'location_id' => $original->location_id,
                'kind' => 'reversal', 'state' => 'posted', 'reference' => 'REV-'.Str::upper((string) Str::ulid()),
                'request_key' => $requestKey, 'payload_hash' => $hash, 'effective_date' => now($this->context->company->timezone)->toDateString(), 'reason' => trim($reason),
                'actor_id' => $actor->id, 'actor_name' => $actor->name, 'posted_by_id' => $actor->id, 'posted_by_name' => $actor->name,
                'posted_at' => now(), 'reversal_of_id' => $original->id,
            ]);
            foreach ($original->lines as $line) {
                $balance = $balances[$line->product_id];
                $compensation = $reversal->lines()->create([
                    'company_id' => $original->company_id, 'product_id' => $line->product_id, 'unit_id' => $line->unit_id,
                    'product_type' => $line->product_type, 'quantity' => $line->quantity, 'unit_cost' => null, 'serials' => $line->serials,
                    'before_quantity' => $balance->quantity, 'before_value' => $balance->value, 'after_quantity' => $line->before_quantity,
                    'after_value' => $line->before_value, 'value_change' => InventoryDecimal::value((string) InventoryDecimal::of($line->value_change)->negated()),
                ]);
                foreach (StockMovement::where('line_id', $line->id)->orderByDesc('id')->get() as $entry) {
                    if ($entry->serial_id) {
                        $serial = ProductSerial::findOrFail($entry->serial_id);
                        $serial->fill($entry->previous_serial ?? ['state' => 'adjusted_out', 'receipt_reversed' => true, 'last_line_id' => null])->save();
                    }
                    $this->movement($actor, $reversal, $compensation, $balance, (string) InventoryDecimal::of((string) $entry->quantity_delta)->negated(), (string) InventoryDecimal::of((string) $entry->value_delta)->negated(), $entry->serial_id, null, $entry->id);
                }
                if (! InventoryDecimal::of((string) $balance->quantity)->isEqualTo($line->before_quantity) || ! InventoryDecimal::of((string) $balance->value)->isEqualTo($line->before_value)) {
                    throw ValidationException::withMessages(['action' => 'Stock history does not reconcile. No reversal was posted.']);
                }
                $balance->last_line_id = $line->previous_line_id;
                $balance->save();
            }
            $original->update(['reversed_at' => now()]);
            app(PurchaseReceiptWorkflow::class)->refresh($original);
            $this->audit($actor, 'inventory.reversed', $reversal);

            return $reversal;
        }, StockDocument::where('company_id', $this->context->id())->whereKey($id)->whereIn('kind', ['purchase', 'sale', 'sale_return', 'service_issue', 'service_return'])->exists());
    }

    private function audit(User $actor, string $event, StockDocument $document): void
    {
        $this->foundation->audit($actor, $event, $document->reference, ['document_id' => $document->id, 'branch_id' => $document->branch_id, 'location_id' => $document->location_id, 'kind' => $document->kind, 'reversal_of_id' => $document->reversal_of_id]);
    }
}
