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
        Schema::create(config('mail.table_prefix') . 'domains', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')->constrained(config('company.table_prefix') . 'companies')->cascadeOnDelete();
            $table->foreignId('server_connection_id')->index('server_connection_id')->nullable()->constrained(config('mail.table_prefix') . 'server_connections')->nullOnDelete();
            $table->string('name')->unique();
            $table->string('dkim_selector')->nullable();
            $table->integer('status')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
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
        Schema::dropIfExists(config('mail.table_prefix') . 'domains');
    }
};
