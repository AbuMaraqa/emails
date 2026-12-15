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
        Schema::create(config('mail.table_prefix') . 'server_connections', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->integer('provider')->default(0);
            $table->string('base_url')->nullable();
            $table->text('credentials')->nullable();
            $table->integer('status')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->index('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('mail.table_prefix') . 'server_connections');
    }
};
