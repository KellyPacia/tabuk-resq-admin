<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Staff accounts stay pending until an administrator approves them.
            $table->timestamp('approved_at')->nullable()->after('is_active');
            $table->timestamp('data_privacy_consented_at')->nullable()->after('approved_at');
        });

        // Accounts created before approval existed keep working.
        DB::table('users')
            ->whereNull('approved_at')
            ->update(['approved_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'data_privacy_consented_at']);
        });
    }
};
