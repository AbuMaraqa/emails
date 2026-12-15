<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create(config('mail.table_prefix') . 'accounts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')->constrained(config('company.table_prefix') . 'companies')->cascadeOnDelete();
            $table->foreignId('domain_id')->constrained(config('mail.table_prefix') . 'domains')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained(config('employee.table_prefix') . 'employees')->nullOnDelete();
            $table->string('local_part', 64);
            $table->string('email')->unique();
            $table->integer('type')->default(1);
            $table->integer('status')->default(1);
            $table->unsignedInteger('quota_mb')->nullable();
            $table->unsignedInteger('used_mb')->nullable();
            $table->string('external_id')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignId('created_by')->index('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletes();
            $table->timestamps();

            $table->unique(['domain_id', 'local_part']);
            $table->index(['company_id', 'status']);
            $table->index('employee_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('mail.table_prefix') . 'accounts');
    }
};
