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
        Schema::create(config('employee.table_prefix') . 'employees', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')->constrained(config('company.table_prefix') . 'companies')->cascadeOnDelete();
            $table->foreignId('department_id')->index('department_id')->nullable()->constrained(config('employee.table_prefix') . 'departments')->nullOnDelete();
            $table->foreignId('user_id')->index('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_number', 50)->nullable();
            $table->string('work_phone', 20)->nullable();
            $table->string('mobile_phone', 20)->nullable();
            $table->string('extension', 10)->nullable();
            $table->string('website')->nullable();
            $table->integer('status')->default(1);
            $table->foreignId('created_by')->index('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletes();
            $table->timestamps();

            $table->unique(['company_id', 'employee_number']);
            $table->index(['company_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('employee.table_prefix') . 'employees');
    }
};
