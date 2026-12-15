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
        Schema::create(config('company.table_prefix') . 'company_user', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')
                ->index('company_id')
                ->constrained(config('company.table_prefix') . 'companies')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->index('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('company.table_prefix') . 'company_user');
    }
};
