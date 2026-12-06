<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pcr_patients', function (Blueprint $table) {
            // Free-text "Injury" column of the monthly report (encrypted in the model)
            $table->text('injury_description')->nullable()->after('condition_status');
        });
    }

    public function down(): void
    {
        Schema::table('pcr_patients', function (Blueprint $table) {
            $table->dropColumn('injury_description');
        });
    }
};
