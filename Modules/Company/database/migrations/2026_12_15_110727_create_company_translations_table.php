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
        Schema::create(config('company.table_prefix') . 'company_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')
                ->index('company_id')
                ->constrained(config('company.table_prefix') . 'companies')
                ->cascadeOnDelete();
            $table->string('locale', 5)->index();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('address')->nullable();
            $table->text('description')->nullable();

            $table->timestamps();

            $table->unique(['company_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('company.table_prefix') . 'company_translations');
    }
};
