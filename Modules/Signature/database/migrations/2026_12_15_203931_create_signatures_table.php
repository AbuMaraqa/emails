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
        Schema::create(config('signature.table_prefix') . 'signatures', function (Blueprint $table) {
            $table->id();

            $table->foreignId('account_id')->constrained(config('mail.table_prefix') . 'accounts')->cascadeOnDelete();
            $table->foreignId('template_version_id')->constrained(config('signature.table_prefix') . 'template_versions')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->longText('html');
            $table->string('hash', 64);
            $table->timestamp('rendered_at')->nullable();
            $table->timestamp('roundcube_synced_at')->nullable();

            $table->timestamps();

            $table->unique(['account_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('signature.table_prefix') . 'signatures');
    }
};
