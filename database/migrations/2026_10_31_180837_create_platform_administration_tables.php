<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_admin_locks', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
        });
        DB::table('platform_admin_locks')->insert(['id' => 1]);
        Schema::create('platform_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_name');
            $table->string('target_email');
            $table->string('event', 80);
            $table->string('operator', 160);
            $table->string('reason', 500);
            $table->string('source', 24)->default('artisan');
            $table->boolean('before_access');
            $table->boolean('after_access');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('platform_admin_locks');
    }
};
