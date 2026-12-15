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
        Schema::create(config('mail.table_prefix') . 'sync_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')->nullable()->constrained(config('company.table_prefix') . 'companies')->cascadeOnDelete();
            $table->foreignId('server_connection_id')->index('server_connection_id')->nullable()->constrained(config('mail.table_prefix') . 'server_connections')->nullOnDelete();
            $table->foreignId('account_id')->index('account_id')->nullable()->constrained(config('mail.table_prefix') . 'accounts')->nullOnDelete();
            $table->integer('direction');
            $table->string('operation', 64);
            $table->integer('status');
            $table->text('message')->nullable();
            $table->json('context')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->foreignId('created_by')->index('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['company_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('mail.table_prefix') . 'sync_logs');
    }
};
