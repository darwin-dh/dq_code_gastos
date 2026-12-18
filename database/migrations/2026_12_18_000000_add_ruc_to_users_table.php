<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('ruc', 13)->nullable()->after('email');
            // Snapshot of the SRI taxpayer record taken when the RUC was registered.
            $table->json('ruc_data')->nullable()->after('ruc');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ruc', 'ruc_data']);
        });
    }
};
