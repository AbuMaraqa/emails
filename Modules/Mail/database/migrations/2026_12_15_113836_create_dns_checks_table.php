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
        Schema::create(config('mail.table_prefix') . 'dns_checks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('domain_id')->constrained(config('mail.table_prefix') . 'domains')->cascadeOnDelete();
            $table->boolean('mx_ok')->default(false);
            $table->boolean('spf_ok')->default(false);
            $table->boolean('dkim_ok')->default(false);
            $table->boolean('dmarc_ok')->default(false);
            $table->boolean('connect_ok')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('checked_at')->nullable();

            $table->timestamps();

            $table->index(['domain_id', 'checked_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('mail.table_prefix') . 'dns_checks');
    }
};
