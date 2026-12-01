<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function fixed(Blueprint $table, string $name, int $precision, int $scale, bool $nullable = false): void
    {
        $column = DB::getDriverName() === 'sqlite' ? $table->string($name, 80) : $table->decimal($name, $precision, $scale);
        if ($nullable) {
            $column->nullable();
        }
    }

    public function up(): void
    {
        foreach (['categories', 'brands', 'units'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('company_id')->constrained()->restrictOnDelete();
                $table->string('name', 160);
                $table->string('name_key', 160);
                $table->string('code', 32);
                $table->boolean('is_active')->default(true);
                if ($name === 'units') {
                    $table->unsignedSmallInteger('quantity_precision')->default(0);
                }
                $table->timestamps();
                $table->unique(['company_id', 'name_key']);
                $table->unique(['company_id', 'code']);
                $table->unique(['id', 'company_id']);
            });
        }
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->string('sku', 64);
            $table->string('barcode', 100)->nullable();
            $table->string('type', 16);
            foreach (['category_id' => 'categories', 'brand_id' => 'brands', 'unit_id' => 'units'] as $column => $target) {
                $table->unsignedBigInteger($column);
                $table->foreign([$column, 'company_id'])->references(['id', 'company_id'])->on($target)->restrictOnDelete();
            }
            $this->fixed($table, 'selling_price', 20, 2);
            $this->fixed($table, 'default_receipt_cost', 24, 8, true);
            $this->fixed($table, 'low_stock_threshold', 24, 6);
            $table->unsignedInteger('warranty_months')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'sku']);
            $table->unique(['company_id', 'barcode']);
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'name']);
        });
        Schema::table('stock_locations', fn (Blueprint $table) => $table->unique(['id', 'company_id', 'branch_id'], 'locations_identity_company_branch'));
        Schema::create('stock_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('location_id');
            $table->foreign(['location_id', 'company_id', 'branch_id'])->references(['id', 'company_id', 'branch_id'])->on('stock_locations')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('state', 16)->default('draft');
            $table->string('reference', 64);
            $table->uuid('request_key');
            $table->string('payload_hash', 64);
            $table->date('effective_date');
            $table->string('reason', 1000);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->foreignId('posted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('posted_by_name')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->unsignedBigInteger('reversal_of_id')->nullable()->unique();
            $table->timestamps();
            $table->unique(['id', 'company_id']);
            $table->unique(['company_id', 'reference']);
            $table->unique(['company_id', 'request_key']);
            $table->foreign(['reversal_of_id', 'company_id'])->references(['id', 'company_id'])->on('stock_documents')->restrictOnDelete();
            $table->index(['company_id', 'location_id', 'id']);
        });
        Schema::create('stock_document_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id');
            $table->string('product_type', 16);
            $this->fixed($table, 'quantity', 24, 6);
            $this->fixed($table, 'unit_cost', 24, 8, true);
            foreach (['before_quantity', 'after_quantity'] as $column) {
                $this->fixed($table, $column, 24, 6, true);
            }
            foreach (['before_value', 'after_value', 'value_change'] as $column) {
                $this->fixed($table, $column, 38, 8, true);
            }
            $table->json('serials');
            $table->boolean('restore_reversed_serials')->default(false);
            $table->foreignId('previous_line_id')->nullable()->constrained('stock_document_lines')->restrictOnDelete();
            $table->foreign(['document_id', 'company_id'])->references(['id', 'company_id'])->on('stock_documents')->restrictOnDelete();
            $table->foreign(['product_id', 'company_id'])->references(['id', 'company_id'])->on('products')->restrictOnDelete();
            $table->foreign(['unit_id', 'company_id'])->references(['id', 'company_id'])->on('units')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['document_id', 'product_id']);
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'product_id']);
        });
        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');
            $this->fixed($table, 'quantity', 24, 6);
            $this->fixed($table, 'value', 38, 8);
            $table->foreignId('last_line_id')->nullable()->constrained('stock_document_lines')->restrictOnDelete();
            $table->timestamps();
            $table->foreign(['location_id', 'company_id', 'branch_id'])->references(['id', 'company_id', 'branch_id'])->on('stock_locations')->restrictOnDelete();
            $table->foreign(['product_id', 'company_id'])->references(['id', 'company_id'])->on('products')->restrictOnDelete();
            $table->unique(['company_id', 'product_id', 'location_id']);
        });
        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('location_id');
            $table->string('number', 120);
            $table->string('state', 20);
            $this->fixed($table, 'receipt_cost', 24, 8);
            $table->boolean('receipt_reversed')->default(false);
            $table->foreignId('last_line_id')->nullable()->constrained('stock_document_lines')->restrictOnDelete();
            $table->timestamps();
            $table->foreign(['product_id', 'company_id'])->references(['id', 'company_id'])->on('products')->restrictOnDelete();
            $table->foreign(['location_id', 'company_id', 'branch_id'])->references(['id', 'company_id', 'branch_id'])->on('stock_locations')->restrictOnDelete();
            $table->unique(['company_id', 'product_id', 'number']);
            $table->unique(['id', 'company_id', 'product_id']);
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('line_id');
            $table->unsignedBigInteger('serial_id')->nullable();
            $this->fixed($table, 'quantity_delta', 24, 6);
            $this->fixed($table, 'value_delta', 38, 8);
            $this->fixed($table, 'resulting_quantity', 24, 6);
            $this->fixed($table, 'resulting_value', 38, 8);
            $table->json('previous_serial')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['location_id', 'company_id', 'branch_id'])->references(['id', 'company_id', 'branch_id'])->on('stock_locations')->restrictOnDelete();
            $table->foreign(['product_id', 'company_id'])->references(['id', 'company_id'])->on('products')->restrictOnDelete();
            $table->foreign(['document_id', 'company_id'])->references(['id', 'company_id'])->on('stock_documents')->restrictOnDelete();
            $table->foreign(['line_id', 'company_id'])->references(['id', 'company_id'])->on('stock_document_lines')->restrictOnDelete();
            $table->foreign(['serial_id', 'company_id', 'product_id'])->references(['id', 'company_id', 'product_id'])->on('product_serials')->restrictOnDelete();
            $table->index(['company_id', 'product_id', 'location_id', 'id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE products ADD CONSTRAINT product_type_valid CHECK (type IN ('stock','serial','service'))");
            DB::statement('ALTER TABLE inventory_balances ADD CONSTRAINT balance_nonnegative CHECK (quantity >= 0 AND value >= 0 AND (quantity <> 0 OR value = 0))');
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_kind_valid CHECK (kind IN ('opening','positive','negative','reversal'))");
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_state_valid CHECK (state IN ('draft','posted'))");
            DB::statement('ALTER TABLE stock_document_lines ADD CONSTRAINT line_quantity_positive CHECK (quantity > 0)');
            DB::statement("ALTER TABLE product_serials ADD CONSTRAINT serial_state_valid CHECK (state IN ('in_stock','adjusted_out'))");
        }
    }

    public function down(): void
    {
        foreach (['stock_movements', 'product_serials', 'inventory_balances', 'stock_document_lines', 'stock_documents', 'products', 'units', 'brands', 'categories'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('stock_locations', fn (Blueprint $table) => $table->dropUnique('locations_identity_company_branch'));
    }
};
