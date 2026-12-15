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
        Schema::create(config('employee.table_prefix') . 'department_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('department_id')
                ->index('department_id')
                ->constrained(config('employee.table_prefix') . 'departments')
                ->cascadeOnDelete();
            $table->string('locale', 5)->index();
            $table->string('name');

            $table->timestamps();

            $table->unique(['department_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('employee.table_prefix') . 'department_translations');
    }
};
