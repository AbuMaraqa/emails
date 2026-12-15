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
        Schema::table(config('signature.table_prefix') . 'signatures', function (Blueprint $table) {
            $table->string('roundcube_hash', 64)->nullable()->after('rendered_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('signature.table_prefix') . 'signatures', function (Blueprint $table) {
            $table->dropColumn('roundcube_hash');
        });
    }
};
