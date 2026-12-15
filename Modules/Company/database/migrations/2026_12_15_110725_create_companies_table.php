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
        Schema::create(config('company.table_prefix') . 'companies', function (Blueprint $table) {
            $table->id();

            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->string('primary_color', 7)->default('#1B2A5E');
            $table->string('secondary_color', 7)->default('#A88433');
            $table->string('phone')->nullable();
            $table->boolean('profile_approval_required')->default(true);
            $table->integer('status')->default(1);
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
        Schema::dropIfExists(config('company.table_prefix') . 'companies');
    }
};
