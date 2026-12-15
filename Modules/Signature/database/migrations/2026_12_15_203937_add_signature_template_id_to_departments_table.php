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
        Schema::table(config('employee.table_prefix') . 'departments', function (Blueprint $table) {
            $table->foreignId('signature_template_id')->nullable()->after('status')->constrained(config('signature.table_prefix') . 'templates')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('employee.table_prefix') . 'departments', function (Blueprint $table) {
            $table->dropForeign(['signature_template_id']);
            $table->dropColumn('signature_template_id');
        });
    }
};
