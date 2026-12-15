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
        Schema::table(config('mail.table_prefix') . 'accounts', function (Blueprint $table) {
            $table->timestamp('signature_failed_at')->nullable()->after('default_signature_locale');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('mail.table_prefix') . 'accounts', function (Blueprint $table) {
            $table->dropColumn('signature_failed_at');
        });
    }
};
