<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function number(Blueprint $t, string $name, int $scale = 2, bool $nullable = false): void
    {
        $c = DB::getDriverName() === 'sqlite' ? $t->string($name, 60) : $t->decimal($name, 38, $scale);
        if ($nullable) {
            $c->nullable();
        }
    }

    private function base(Blueprint $t, bool $request = false, bool $branch = true): void
    {
        $t->id();
        $t->foreignId('company_id')->constrained()->restrictOnDelete();
        $t->unique(['id', 'company_id']);
        if ($branch) {
            $this->ref($t, 'branch_id', 'branches');
            $t->index(['company_id', 'branch_id', 'id']);
        }
        if ($request) {
            $t->uuid('request_key');
            $t->string('payload_hash', 64);
            $t->unique(['company_id', 'request_key']);
        }
    }

    private function ref(Blueprint $t, string $name, string $table, bool $nullable = false): void
    {
        $c = $t->unsignedBigInteger($name);
        if ($nullable) {
            $c->nullable();
        }
        if ($table === 'stock_locations') {
            $t->foreign([$name, 'company_id', 'branch_id'])->references(['id', 'company_id', 'branch_id'])->on($table)->restrictOnDelete();
        } else {
            $t->foreign([$name, 'company_id'])->references(['id', 'company_id'])->on($table)->restrictOnDelete();
        }
    }

    private function actor(Blueprint $t): void
    {
        $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
        $t->string('actor_name');
    }

    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $this->base($t, false, false);
            $t->string('code', 40);
            $t->string('name', 200);
            $t->string('phone', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('address', 1000)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unique(['company_id', 'code']);
            $t->timestamps();
        });
        Schema::create('cash_registers', function (Blueprint $t) {
            $this->base($t);
            $t->string('name', 160);
            $t->string('code', 40);
            $t->boolean('is_active')->default(true);
            $t->unique(['company_id', 'code']);
            $t->timestamps();
        });
        Schema::create('register_sessions', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'register_id', 'cash_registers');
            $t->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $t->string('cashier_name');
            $t->char('currency', 3);
            $t->string('state', 16);
            $this->number($t, 'opening_float');
            $this->number($t, 'expected_cash');
            $this->number($t, 'closing_count', 2, true);
            $this->number($t, 'variance', 2, true);
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->string('closed_by')->nullable();
            $t->string('close_reason', 1000)->nullable();
            $this->actor($t);
            $t->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX register_one_open_session ON register_sessions (register_id) WHERE state = 'open'");
        Schema::create('pos_carts', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'location_id', 'stock_locations');
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('name', 120);
            $t->string('state', 16);
            $t->unsignedInteger('version');
            $t->json('payload');
            $t->timestamps();
        });
        Schema::create('sales_invoices', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'location_id', 'stock_locations');
            $this->ref($t, 'customer_id', 'customers', true);
            $this->ref($t, 'cart_id', 'pos_carts', true);
            $t->string('reference', 64);
            $t->unique(['company_id', 'reference']);
            $t->char('currency', 3);
            $t->string('state', 16);
            $t->json('company_snapshot');
            $t->json('branch_snapshot');
            $t->json('customer_snapshot')->nullable();
            $t->string('location_name');
            $t->text('notes')->nullable();
            foreach (['gross', 'line_discount', 'order_discount', 'total', 'collected_amount', 'credited_amount', 'outstanding'] as $n) {
                $this->number($t, $n);
            }$t->json('print_snapshot')->nullable();
            $t->timestamp('posted_at')->nullable();
            $this->actor($t);
            $t->timestamps();
            $t->index(['company_id', 'customer_id', 'branch_id']);
        });
        Schema::create('sales_lines', function (Blueprint $t) {
            $this->base($t, false, false);
            $this->ref($t, 'sale_id', 'sales_invoices');
            $this->ref($t, 'product_id', 'products');
            $t->unsignedInteger('position');
            $t->string('name', 200);
            $t->string('sku', 64);
            $t->string('product_type', 16);
            $t->unsignedBigInteger('unit_id');
            $t->string('unit_code', 32);
            $t->unsignedSmallInteger('quantity_precision');
            $this->number($t, 'quantity', 6);
            foreach (['unit_price', 'gross', 'line_discount', 'order_discount', 'net', 'returned_credit'] as $n) {
                $this->number($t, $n);
            }$this->number($t, 'returned_quantity', 6);
            $this->number($t, 'restocked_quantity', 6);
            $this->number($t, 'issue_value', 8);
            $this->number($t, 'restocked_value', 8);
            $t->json('serials');
            $t->unique(['sale_id', 'product_id']);
            $t->timestamps();
        });
        Schema::create('customer_collections', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'customer_id', 'customers', true);
            $this->ref($t, 'sale_id', 'sales_invoices', true);
            $this->ref($t, 'session_id', 'register_sessions', true);
            $t->char('currency', 3);
            $t->string('method', 16);
            $t->string('reference', 100);
            $t->string('state', 16);
            foreach (['amount', 'tendered', 'change_amount', 'allocated_amount', 'unallocated_amount', 'refunded_amount', 'reversed_amount'] as $n) {
                $this->number($t, $n);
            }$t->timestamp('recorded_at');
            $t->timestamp('reversed_at')->nullable();
            $t->text('notes')->nullable();
            $t->string('reversal_reason', 1000)->nullable();
            $this->actor($t);
            $t->timestamps();
            $t->index(['company_id', 'customer_id', 'branch_id', 'state']);
        });
        Schema::create('customer_allocations', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'collection_id', 'customer_collections');
            $this->ref($t, 'sale_id', 'sales_invoices');
            $this->number($t, 'amount');
            $this->number($t, 'reversed_amount');
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('sales_returns', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'sale_id', 'sales_invoices');
            $this->ref($t, 'customer_id', 'customers', true);
            $t->string('reference', 64);
            $t->unique(['company_id', 'reference']);
            $t->char('currency', 3);
            $t->string('state', 16);
            $t->string('reason', 1000);
            foreach (['total', 'receivable_applied', 'refundable_amount', 'refunded_amount'] as $n) {
                $this->number($t, $n);
            }$t->timestamp('posted_at')->nullable();
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('sales_return_lines', function (Blueprint $t) {
            $this->base($t, false, false);
            $this->ref($t, 'return_id', 'sales_returns');
            $this->ref($t, 'sale_line_id', 'sales_lines');
            $this->number($t, 'quantity', 6);
            $this->number($t, 'credit');
            $this->number($t, 'restock_value', 8);
            $t->string('disposition', 24);
            $t->json('serials');
            $t->timestamps();
            $t->unique(['return_id', 'sale_line_id']);
        });
        Schema::create('collection_allocation_reversals', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'allocation_id', 'customer_allocations');
            $this->ref($t, 'return_id', 'sales_returns', true);
            $this->number($t, 'amount');
            $t->string('reason', 1000);
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('customer_refunds', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'return_id', 'sales_returns', true);
            $this->ref($t, 'customer_id', 'customers', true);
            $this->ref($t, 'sale_id', 'sales_invoices', true);
            $this->ref($t, 'session_id', 'register_sessions', true);
            $t->char('currency', 3);
            $this->number($t, 'amount');
            $t->string('method', 16);
            $t->string('reference', 100);
            $t->string('reason', 1000);
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('refund_fundings', function (Blueprint $t) {
            $this->base($t, false, false);
            $this->ref($t, 'refund_id', 'customer_refunds');
            $this->ref($t, 'collection_id', 'customer_collections');
            $this->number($t, 'amount');
            $t->timestamps();
        });
        Schema::create('cash_entries', function (Blueprint $t) {
            $this->base($t, true);
            $this->ref($t, 'session_id', 'register_sessions');
            $this->ref($t, 'collection_id', 'customer_collections', true);
            $this->ref($t, 'refund_id', 'customer_refunds', true);
            $t->string('kind', 24);
            $this->number($t, 'amount');
            $t->string('reason', 1000);
            $this->actor($t);
            $t->timestamps();
            $t->unique(['collection_id', 'kind']);
            $t->unique('refund_id');
        });
        Schema::table('stock_documents', function (Blueprint $t) {
            $this->ref($t, 'sale_id', 'sales_invoices', true);
            $this->ref($t, 'sales_return_id', 'sales_returns', true);
            $t->unique('sale_id');
            $t->unique('sales_return_id');
        });
        Schema::table('stock_document_lines', function (Blueprint $t) {
            $this->ref($t, 'sale_line_id', 'sales_lines', true);
            $this->ref($t, 'sales_return_line_id', 'sales_return_lines', true);
            $this->number($t, 'return_value', 8, true);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_documents DROP CONSTRAINT document_kind_valid');
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_kind_valid CHECK (kind IN ('opening','positive','negative','reversal','purchase','sale','sale_return'))");
            DB::statement('ALTER TABLE product_serials DROP CONSTRAINT serial_state_valid');
            DB::statement("ALTER TABLE product_serials ADD CONSTRAINT serial_state_valid CHECK (state IN ('in_stock','adjusted_out','sold'))");
            DB::statement('ALTER TABLE sales_invoices ADD CONSTRAINT sale_money_bounds CHECK (total>=0 AND collected_amount>=0 AND credited_amount>=0 AND outstanding>=0 AND total=collected_amount+credited_amount+outstanding)');
            DB::statement('ALTER TABLE customer_collections ADD CONSTRAINT collection_money_bounds CHECK (amount>0 AND allocated_amount>=0 AND unallocated_amount>=0 AND refunded_amount>=0 AND amount=allocated_amount+unallocated_amount+refunded_amount+reversed_amount AND tendered>=amount AND change_amount=tendered-amount)');
            DB::statement('ALTER TABLE sales_lines ADD CONSTRAINT sale_return_bounds CHECK (quantity>0 AND returned_quantity>=0 AND returned_quantity<=quantity AND restocked_quantity>=0 AND restocked_quantity<=returned_quantity AND returned_credit>=0 AND returned_credit<=net)');
            DB::statement('ALTER TABLE register_sessions ADD CONSTRAINT register_cash_bounds CHECK (opening_float>=0 AND expected_cash>=0)');
        }
    }

    public function down(): void
    {
        if (DB::table('sales_invoices')->exists() || DB::table('register_sessions')->exists() || DB::table('customer_collections')->exists()) {
            throw new RuntimeException('Sales/cash history exists; use a forward migration.');
        }
        Schema::table('stock_document_lines', function (Blueprint $t) {
            $t->dropForeign(['sale_line_id', 'company_id']);
            $t->dropForeign(['sales_return_line_id', 'company_id']);
            $t->dropColumn(['sale_line_id', 'sales_return_line_id', 'return_value']);
        });
        Schema::table('stock_documents', function (Blueprint $t) {
            $t->dropForeign(['sale_id', 'company_id']);
            $t->dropForeign(['sales_return_id', 'company_id']);
            $t->dropUnique(['sale_id']);
            $t->dropUnique(['sales_return_id']);
            $t->dropColumn(['sale_id', 'sales_return_id']);
        });
        foreach (['cash_entries', 'refund_fundings', 'customer_refunds', 'collection_allocation_reversals', 'sales_return_lines', 'sales_returns', 'customer_allocations', 'customer_collections', 'sales_lines', 'sales_invoices', 'pos_carts', 'register_sessions', 'cash_registers', 'customers'] as $n) {
            Schema::dropIfExists($n);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_documents DROP CONSTRAINT document_kind_valid');
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_kind_valid CHECK (kind IN ('opening','positive','negative','reversal','purchase'))");
            DB::statement('ALTER TABLE product_serials DROP CONSTRAINT serial_state_valid');
            DB::statement("ALTER TABLE product_serials ADD CONSTRAINT serial_state_valid CHECK (state IN ('in_stock','adjusted_out'))");
        }
    }
};
