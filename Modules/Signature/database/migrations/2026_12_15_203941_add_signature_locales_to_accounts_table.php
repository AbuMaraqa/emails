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
            $table->json('signature_locales')->nullable()->after('status');
            $table->string('default_signature_locale', 5)->default('ar')->after('signature_locales');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('mail.table_prefix') . 'accounts', function (Blueprint $table) {
            $table->dropColumn(['signature_locales', 'default_signature_locale']);
        });
    }
};
