<?php

namespace App;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrderLine;
use App\Models\SalesLine;
use App\Models\StockDocumentLine;
use App\Models\Unit;
use App\Models\User;
use Brick\Math\Exception\RoundingNecessaryException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CatalogService
{
    public function __construct(private CompanyContext $context, private FoundationService $foundation) {}

    public function model(string $section): string
    {
        return match ($section) {
            'categories' => Category::class, 'brands' => Brand::class, 'units' => Unit::class
        };
    }

    public function saveSetup(User $actor, string $section, array $data, ?int $id): Model
    {
        return $this->foundation->change($actor, 'catalog.'.$section.'.manage', function () use ($actor, $section, $data, $id) {
            $class = $this->model($section);
            $record = $id ? $class::where('company_id', $this->context->id())->lockForUpdate()->findOrFail($id) : new $class(['company_id' => $this->context->id()]);
            if ($section === 'units' && $id && (int) $record->quantity_precision !== (int) $data['quantity_precision'] && Schema::hasTable('sales_lines') && SalesLine::where('company_id', $this->context->id())->where('unit_id', $id)->exists()) {
                throw ValidationException::withMessages(['quantity_precision' => 'Quantity precision cannot change after sales history.']);
            }
            if ($section === 'units' && $id && (int) $record->quantity_precision !== (int) $data['quantity_precision'] && Schema::hasTable('purchase_order_lines') && PurchaseOrderLine::where('company_id', $this->context->id())->where('unit_id', $id)->whereHas('order', fn ($q) => $q->whereNotNull('confirmed_at'))->exists()) {
                throw ValidationException::withMessages(['quantity_precision' => 'Quantity precision cannot change after confirmed purchasing history.']);
            }
            if ($section === 'units' && $id && (int) $record->quantity_precision !== (int) $data['quantity_precision'] && StockDocumentLine::where('company_id', $this->context->id())->where('unit_id', $id)->whereHas('document', fn ($query) => $query->where('state', 'posted'))->exists()) {
                throw ValidationException::withMessages(['quantity_precision' => 'Quantity precision cannot change after posted stock history.']);
            }
            $record->fill($data)->save();
            $this->foundation->audit($actor, $section.'.saved', $record->name, ['id' => $record->id, 'code' => $record->code, 'is_active' => $record->is_active]);

            return $record;
        });
    }

    public function saveProduct(User $actor, array $data, ?int $id): Product
    {
        return $this->foundation->change($actor, $id ? 'products.update' : 'products.create', function () use ($actor, $data, $id) {
            $product = $id ? Product::where('company_id', $this->context->id())->lockForUpdate()->findOrFail($id) : new Product(['company_id' => $this->context->id()]);
            if ($id && ($product->type !== $data['type'] || $product->unit_id !== (int) $data['unit_id']) && Schema::hasTable('sales_lines') && SalesLine::where('company_id', $this->context->id())->where('product_id', $id)->exists()) {
                throw ValidationException::withMessages(['type' => 'Product type and unit cannot change after sales history.']);
            }
            if ($id && ($product->type !== $data['type'] || $product->unit_id !== (int) $data['unit_id']) && Schema::hasTable('purchase_order_lines') && PurchaseOrderLine::where('company_id', $this->context->id())->where('product_id', $id)->whereHas('order', fn ($q) => $q->whereNotNull('confirmed_at'))->exists()) {
                throw ValidationException::withMessages(['type' => 'Product type and unit cannot change after confirmed purchasing history.']);
            }
            if ($id && ($product->type !== $data['type'] || $product->unit_id !== (int) $data['unit_id']) && StockDocumentLine::where('company_id', $this->context->id())->where('product_id', $id)->whereHas('document', fn ($q) => $q->where('state', 'posted'))->exists()) {
                throw ValidationException::withMessages(['type' => 'Product type and base unit cannot change after posted stock history.']);
            }
            foreach (['category_id' => Category::class, 'brand_id' => Brand::class, 'unit_id' => Unit::class] as $key => $class) {
                $reference = $class::where('company_id', $this->context->id())->findOrFail($data[$key]);
                if (! $reference->is_active && (! $id || (int) $data[$key] !== $product->$key)) {
                    throw ValidationException::withMessages([$key => 'Choose an active catalog record.']);
                }
            }
            $unit = Unit::findOrFail($data['unit_id']);
            if ($data['type'] === 'serial' && $unit->quantity_precision !== 0) {
                throw ValidationException::withMessages(['unit_id' => 'Serial-tracked products require a whole-unit base unit.']);
            }
            if ($data['type'] === 'service' && ! InventoryDecimal::of($data['low_stock_threshold'])->isZero()) {
                throw ValidationException::withMessages(['low_stock_threshold' => 'Non-stock services must have a zero stock threshold.']);
            }
            try {
                InventoryDecimal::of($data['low_stock_threshold'])->toScale($unit->quantity_precision);
            } catch (RoundingNecessaryException) {
                throw ValidationException::withMessages(['low_stock_threshold' => 'The threshold exceeds the base unit quantity precision.']);
            }
            $data['selling_price'] = InventoryDecimal::money($data['selling_price']);
            $data['low_stock_threshold'] = InventoryDecimal::quantity($data['low_stock_threshold']);
            if (! $actor->can('products.view_cost')) {
                unset($data['default_receipt_cost']);
            } elseif (isset($data['default_receipt_cost'])) {
                if ($data['type'] === 'service') {
                    throw ValidationException::withMessages(['default_receipt_cost' => 'Non-stock services do not have receipt costs.']);
                }
                $data['default_receipt_cost'] = InventoryDecimal::value($data['default_receipt_cost']);
            }
            if ($data['type'] === 'service') {
                $data['default_receipt_cost'] = null;
            }
            $before = Arr::except($product->getAttributes(), ['default_receipt_cost']);
            $product->fill($data)->save();
            $this->foundation->audit($actor, $id ? 'product.updated' : 'product.created', $product->sku, ['before' => $before, 'after' => Arr::except($data, ['default_receipt_cost'])]);

            return $product;
        });
    }
}
