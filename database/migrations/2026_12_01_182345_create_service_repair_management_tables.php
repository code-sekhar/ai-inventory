<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function decimal(Blueprint $t, string $name, int $scale = 2, bool $zero = false): void
    {
        $c = DB::getDriverName() === 'sqlite' ? $t->string($name, 60) : $t->decimal($name, 38, $scale);
        if ($zero) {
            $c->default($scale === 2 ? '0.00' : ($scale === 6 ? '0.000000' : '0.00000000'));
        }
    }

    private function ref(Blueprint $t, string $name, string $table, bool $nullable = false): void
    {
        $c = $t->unsignedBigInteger($name);
        if ($nullable) {
            $c->nullable();
        }$columns = [$name, 'company_id'];
        $refs = ['id', 'company_id'];
        if ($table === 'stock_locations') {
            $columns[] = 'branch_id';
            $refs[] = 'branch_id';
        }if ($table === 'product_serials') {
            $columns[] = 'product_id';
            $refs[] = 'product_id';
        }$t->foreign($columns)->references($refs)->on($table)->restrictOnDelete();
    }

    private function base(Blueprint $t, bool $branch = true): void
    {
        $t->id();
        $t->foreignId('company_id')->constrained()->restrictOnDelete();
        $t->unique(['id', 'company_id']);
        if ($branch) {
            $this->ref($t, 'branch_id', 'branches');
            $t->index(['company_id', 'branch_id', 'id']);
        }
    }

    private function actor(Blueprint $t): void
    {
        $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
        $t->string('actor_name');
    }

    public function up(): void
    {
        Schema::create('customer_devices', function (Blueprint $t) {
            $this->base($t, false);
            $this->ref($t, 'customer_id', 'customers');
            foreach (['device_type', 'brand', 'model'] as $n) {
                $t->string($n, 160);
            }$t->string('serial', 120)->nullable();
            $t->timestamps();
        });
        Schema::create('service_jobs', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'location_id', 'stock_locations');
            $this->ref($t, 'customer_id', 'customers');
            $this->ref($t, 'device_id', 'customer_devices');
            $this->ref($t, 'parent_id', 'service_jobs', true);
            $this->ref($t, 'invoice_id', 'sales_invoices', true);
            $t->unique('invoice_id');
            $t->string('reference', 64);
            $t->unique(['company_id', 'reference']);
            $t->unsignedInteger('version')->default(1);
            $t->string('status', 40);
            $t->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('technician_name')->nullable();
            $t->json('intake_snapshot');
            $t->text('complaint');
            $t->text('condition');
            $t->text('accessories');
            $t->text('customer_supplied_parts')->nullable();
            $t->string('acknowledgement', 200);
            $t->date('expected_date')->nullable();
            $t->json('qc')->nullable();
            $t->json('delivery')->nullable();
            $t->date('warranty_start')->nullable();
            $t->unsignedInteger('warranty_days')->default(0);
            $t->text('warranty_terms')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $this->actor($t);
            $t->timestamps();
            $t->index(['company_id', 'technician_id', 'status']);
        });
        Schema::create('service_events', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $t->uuid('request_key');
            $t->unique(['company_id', 'request_key']);
            $t->string('payload_hash', 64);
            $t->string('action', 40);
            $t->string('reason', 2000);
            $t->string('visibility', 20)->default('internal');
            $t->json('data');
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('service_estimates', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $t->unsignedInteger('version');
            $t->unique(['job_id', 'version']);
            $t->json('lines');
            $this->decimal($t, 'total');
            $t->char('currency', 3);
            $this->actor($t);
            $t->timestamps();
        });
        Schema::table('service_jobs', fn (Blueprint $t) => $this->ref($t, 'estimate_id', 'service_estimates', true));
        Schema::create('service_approvals', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $this->ref($t, 'estimate_id', 'service_estimates');
            $t->unique('estimate_id');
            $t->boolean('approved');
            $t->string('channel', 40);
            $t->string('customer_name', 200);
            $t->string('note', 2000);
            $t->timestamp('recorded_at');
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('service_photos', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $t->string('path');
            $t->string('mime', 50);
            $t->unsignedInteger('size');
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('service_reservations', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $this->ref($t, 'product_id', 'products');
            $this->ref($t, 'location_id', 'stock_locations');
            $this->ref($t, 'serial_id', 'product_serials', true);
            $this->decimal($t, 'quantity', 6);
            $this->decimal($t, 'remaining', 6);
            $t->string('state', 16);
            $this->actor($t);
            $t->timestamps();
            $t->index(['company_id', 'product_id', 'location_id', 'state']);
        });
        DB::statement("CREATE UNIQUE INDEX service_serial_reserved_once ON service_reservations (serial_id) WHERE state='active' AND serial_id IS NOT NULL");
        Schema::create('service_consumptions', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $this->ref($t, 'reservation_id', 'service_reservations');
            $this->ref($t, 'product_id', 'products');
            $this->ref($t, 'location_id', 'stock_locations');
            $this->ref($t, 'document_id', 'stock_documents', true);
            $t->unique('document_id');
            $this->decimal($t, 'quantity', 6);
            $this->decimal($t, 'value', 8, true);
            $this->decimal($t, 'returned_quantity', 6, true);
            $this->decimal($t, 'returned_value', 8, true);
            $t->boolean('installed')->default(false);
            $t->json('serials');
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('service_part_returns', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $this->ref($t, 'consumption_id', 'service_consumptions');
            $this->ref($t, 'document_id', 'stock_documents', true);
            $t->unique('document_id');
            $this->decimal($t, 'quantity', 6);
            $this->decimal($t, 'value', 8);
            $t->json('serials');
            $t->string('reason', 2000);
            $this->actor($t);
            $t->timestamps();
        });
        Schema::create('service_deposits', function (Blueprint $t) {
            $this->base($t);
            $this->ref($t, 'job_id', 'service_jobs');
            $this->ref($t, 'collection_id', 'customer_collections');
            $this->decimal($t, 'amount');
            $this->decimal($t, 'remaining');
            $this->decimal($t, 'allocated', 2, true);
            $this->decimal($t, 'released', 2, true);
            $this->actor($t);
            $t->timestamps();
        });
        Schema::table('customer_allocations', fn (Blueprint $t) => $this->ref($t, 'service_deposit_id', 'service_deposits', true));
        Schema::table('customer_collections', fn (Blueprint $t) => $this->decimal($t, 'earmarked_amount', 2, true));
        Schema::table('sales_invoices', function (Blueprint $t) {
            $this->ref($t, 'service_job_id', 'service_jobs', true);
            $t->unique('service_job_id');
        });
        Schema::table('sales_lines', function (Blueprint $t) {
            $t->json('service_consumption_ids')->nullable();
        });
        Schema::table('stock_documents', function (Blueprint $t) {
            $this->ref($t, 'service_consumption_id', 'service_consumptions', true);
            $this->ref($t,'service_part_return_id','service_part_returns',true);
            $t->unique('service_consumption_id');
            $t->unique('service_part_return_id');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE customer_collections DROP CONSTRAINT collection_money_bounds');
            DB::statement('ALTER TABLE customer_collections ADD CONSTRAINT collection_money_bounds CHECK(amount>0 AND allocated_amount>=0 AND unallocated_amount>=0 AND refunded_amount>=0 AND reversed_amount>=0 AND earmarked_amount>=0 AND amount=allocated_amount+unallocated_amount+refunded_amount+reversed_amount+earmarked_amount AND tendered>=amount AND change_amount=tendered-amount)');
            DB::statement('ALTER TABLE stock_documents DROP CONSTRAINT document_kind_valid');
            DB::statement("ALTER TABLE stock_documents ADD CONSTRAINT document_kind_valid CHECK(kind IN ('opening','positive','negative','reversal','purchase','sale','sale_return','service_issue','service_return'))");
            DB::statement('ALTER TABLE product_serials DROP CONSTRAINT serial_state_valid');
            DB::statement("ALTER TABLE product_serials ADD CONSTRAINT serial_state_valid CHECK(state IN ('in_stock','adjusted_out','sold','service_used'))");
            DB::statement("ALTER TABLE service_reservations ADD CONSTRAINT service_reservation_bounds CHECK(quantity>0 AND remaining>=0 AND remaining<=quantity AND ((state='active' AND remaining>0) OR (state IN ('released','consumed') AND remaining=0)))");
            DB::statement('ALTER TABLE service_consumptions ADD CONSTRAINT service_consumption_bounds CHECK(quantity>0 AND returned_quantity>=0 AND returned_quantity<=quantity AND value>=0 AND returned_value>=0 AND returned_value<=value)');
            DB::statement('ALTER TABLE service_deposits ADD CONSTRAINT service_deposit_bounds CHECK(amount>0 AND remaining>=0 AND allocated>=0 AND released>=0 AND amount=remaining+allocated+released)');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Service history uses forward-only corrections; restore a verified backup instead of destructive rollback.');
    }
};
