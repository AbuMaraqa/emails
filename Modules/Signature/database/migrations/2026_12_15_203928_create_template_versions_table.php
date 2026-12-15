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
        Schema::create(config('signature.table_prefix') . 'template_versions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('template_id')->constrained(config('signature.table_prefix') . 'templates')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('layout', 50);
            $table->json('settings');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->unique(['template_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('signature.table_prefix') . 'template_versions');
    }
};
