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
        Schema::create(config('employee.table_prefix') . 'employee_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')
                ->index('employee_id')
                ->constrained(config('employee.table_prefix') . 'employees')
                ->cascadeOnDelete();
            $table->string('locale', 5)->index();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('job_title')->nullable();
            $table->string('work_location')->nullable();

            $table->timestamps();

            $table->unique(['employee_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('employee.table_prefix') . 'employee_translations');
    }
};
