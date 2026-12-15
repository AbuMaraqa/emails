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
        Schema::create(config('employee.table_prefix') . 'profile_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')->constrained(config('company.table_prefix') . 'companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->index('employee_id')->constrained(config('employee.table_prefix') . 'employees')->cascadeOnDelete();
            $table->json('changes');
            $table->integer('status')->default(0);
            $table->foreignId('reviewed_by')->index('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('employee.table_prefix') . 'profile_requests');
    }
};
