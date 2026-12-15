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
        Schema::table(config('company.table_prefix') . 'companies', function (Blueprint $table) {
            $table->string('signature_token', 40)->nullable()->unique()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('company.table_prefix') . 'companies', function (Blueprint $table) {
            $table->dropUnique(['signature_token']);
            $table->dropColumn('signature_token');
        });
    }
};
