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
        Schema::create(config('employee.table_prefix') . 'social_links', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')
                ->index('employee_id')
                ->constrained(config('employee.table_prefix') . 'employees')
                ->cascadeOnDelete();
            $table->integer('platform');
            $table->string('url', 2048);
            $table->integer('sort_order')->default(0);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('employee.table_prefix') . 'social_links');
    }
};
