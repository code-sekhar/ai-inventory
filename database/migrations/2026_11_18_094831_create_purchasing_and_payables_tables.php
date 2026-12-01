<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function decimal(Blueprint $table, string $name, int $scale = 6, bool $nullable = false): void
    {
        $column = DB::getDriverName() === 'sqlite' ? $table->string($name, 60) : $table->decimal($name, 38, $scale);
        if ($nullable) {
            $column->nullable();
        }
    }

    private function identity(Blueprint $table, bool $request = false): void
    {
        $table->id();
        $table->foreignId('company_id')->constrained()->restrictOnDelete();
        $table->unique(['id', 'company_id']);
        if ($request) {
            $table->uuid('request_key');
            $table->string('payload_hash', 64);
            $table->unique(['company_id', 'request_key']);
            $table->string('actor_name');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
        }
    }

    private function reference(Blueprint $table, string $column, string $target): void
    {
        $table->unsignedBigInteger($column);
        $table->foreign([$column, 'company_id'])->references(['id', 'company_id'])->on($target)->restrictOnDelete();
    }

    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $this->identity($t);
            $t->string('code', 40);
            $t->string('name', 200);
            $t->string('contact_person', 160)->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('address', 1000)->nullable();
            $t->string('tax_identifier', 100)->nullable();
            $t->string('payment_terms', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unique(['company_id', 'code']);
            $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $this->identity($t, true);
            $this->reference($t, 'supplier_id', 'suppliers');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('location_id');
            $t->foreign(['location_id', 'company_id', 'branch_id'])->references(['id', 'company_id', 'branch_id'])->on('stock_locations')->restrictOnDelete();
            $t->string('reference', 80);
            $t->unique(['company_id', 'reference']);
            $t->string('supplier_name', 200);
            $t->json('supplier_snapshot');
            $t->char('currency', 3);
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->text('notes')->nullable();
            $t->string('state', 16)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $this->decimal($t, 'total', 2);
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('close_reason')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'branch_id', 'state']);
        });
        Schema::create('purchase_order_lines', function (Blueprint $t) {
            $this->identity($t);
            $this->reference($t, 'purchase_order_id', 'purchase_orders');
            $this->reference($t, 'product_id', 'products');
            $t->unsignedBigInteger('unit_id');
            $t->foreign(['unit_id', 'company_id'])->references(['id', 'company_id'])->on('units')->restrictOnDelete();
            $t->string('product_type', 16);
            $t->string('product_name', 200);
            $t->string('sku', 64);
            $t->string('unit_code', 32);
            $this->decimal($t, 'quantity');
            $this->decimal($t, 'received_quantity');
            $this->decimal($t, 'unit_cost', 8);
            $this->decimal($t, 'amount', 2);
            $t->unique(['purchase_order_id', 'product_id']);
            $t->timestamps();
        });
        Schema::table('stock_documents', function (Blueprint $t) {
            $t->unsignedBigInteger('purchase_order_id')->nullable();
            $t->foreign(['purchase_order_id', 'company_id'])->references(['id', 'company_id'])->on('purchase_orders')->restrictOnDelete();
        });
        Schema::table('stock_document_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('purchase_order_line_id')->nullable();
            $t->foreign(['purchase_order_line_id', 'company_id'])->references(['id', 'company_id'])->on('purchase_order_lines')->restrictOnDelete();
        });
        Schema::create('receipt_portions', function (Blueprint $t) {
            $this->identity($t);
            $this->reference($t, 'document_id', 'stock_documents');
            $this->reference($t, 'line_id', 'stock_document_lines');
            $this->reference($t, 'purchase_order_id', 'purchase_orders');
            $t->string('serial_number', 120)->nullable();
            $t->string('label', 350);
            $this->decimal($t, 'quantity');
            $this->decimal($t, 'unit_cost', 8);
            $t->timestamps();
        });
        Schema::create('supplier_bills', function (Blueprint $t) {
            $this->identity($t, true);
            $this->reference($t, 'supplier_id', 'suppliers');
            $this->reference($t, 'purchase_order_id', 'purchase_orders');
            $t->unsignedBigInteger('branch_id');
            $t->foreign(['branch_id', 'company_id'])->references(['id', 'company_id'])->on('branches')->restrictOnDelete();
            $t->string('supplier_name', 200);
            $t->char('currency', 3);
            $t->string('reference', 100);
            $t->string('reference_key', 100);
            $t->unique(['company_id', 'supplier_id', 'reference_key']);
            $t->date('invoice_date');
            $t->date('due_date');
            $t->string('state', 16)->default('draft');
            $this->decimal($t, 'total', 2);
            $t->timestamp('posted_at')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'branch_id', 'state', 'due_date']);
        });
        Schema::create('supplier_bill_lines', function (Blueprint $t) {
            $this->identity($t);
            $this->reference($t, 'supplier_bill_id', 'supplier_bills');
            $this->reference($t, 'receipt_portion_id', 'receipt_portions');
            $this->decimal($t, 'quantity');
            $this->decimal($t, 'unit_cost', 8);
            $this->decimal($t, 'amount', 2, true);
            $t->unique(['supplier_bill_id', 'receipt_portion_id']);
            $t->timestamps();
        });
        Schema::create('supplier_payments', function (Blueprint $t) {
            $this->identity($t, true);
            $this->reference($t, 'supplier_id', 'suppliers');
            $t->unsignedBigInteger('branch_id');
            $t->foreign(['branch_id', 'company_id'])->references(['id', 'company_id'])->on('branches')->restrictOnDelete();
            $t->string('supplier_name', 200);
            $t->char('currency', 3);
            $t->date('payment_date');
            $this->decimal($t, 'amount', 2);
            $t->string('method', 24);
            $t->string('reference', 100);
            $t->text('notes')->nullable();
            $t->string('state', 16)->default('draft');
            $t->timestamp('posted_at')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'branch_id', 'state']);
        });
        Schema::create('supplier_allocations', function (Blueprint $t) {
            $this->identity($t, true);
            $this->reference($t, 'supplier_payment_id', 'supplier_payments');
            $this->reference($t, 'supplier_bill_id', 'supplier_bills');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('supplier_id');
            $t->char('currency', 3);
            $this->decimal($t, 'amount', 2);
            $t->timestamp('reversed_at')->nullable();
            $t->string('reversed_by')->nullable();
            $t->text('reversal_reason')->nullable();
            $t->timestamps();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_documents DROP CONSTRAINT document_kind_valid');
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_kind_valid CHECK (kind IN ('opening','positive','negative','reversal','purchase'))");
            DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT purchase_line_bounds CHECK (quantity > 0 AND received_quantity >= 0 AND received_quantity <= quantity AND unit_cost >= 0)');
            DB::statement('ALTER TABLE supplier_payments ADD CONSTRAINT supplier_payment_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE supplier_allocations ADD CONSTRAINT supplier_allocation_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')->exists() || DB::table('supplier_payments')->exists()) {
            throw new RuntimeException('Purchasing history exists. Use a forward migration instead of dropping historical records.');
        }
        foreach (['supplier_allocations', 'supplier_payments', 'supplier_bill_lines', 'supplier_bills', 'receipt_portions'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('stock_document_lines', function (Blueprint $t) {
            $t->dropForeign(['purchase_order_line_id', 'company_id']);
            $t->dropColumn('purchase_order_line_id');
        });
        Schema::table('stock_documents', function (Blueprint $t) {
            $t->dropForeign(['purchase_order_id', 'company_id']);
            $t->dropColumn('purchase_order_id');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_documents DROP CONSTRAINT document_kind_valid');
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_kind_valid CHECK (kind IN ('opening','positive','negative','reversal'))");
        }
        foreach (['purchase_order_lines', 'purchase_orders', 'suppliers'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
