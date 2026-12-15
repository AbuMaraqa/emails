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
        Schema::create(config('signature.table_prefix') . 'templates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')->nullable()->constrained(config('company.table_prefix') . 'companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('layout', 50);
            $table->json('settings');
            $table->integer('status')->default(0);
            $table->boolean('is_locked')->default(false);
            $table->foreignId('created_by')->index('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('signature.table_prefix') . 'templates');
    }
};
