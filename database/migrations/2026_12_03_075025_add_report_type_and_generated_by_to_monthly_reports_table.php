<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_reports', function (Blueprint $table) {
            $table->string('report_type')->default('monthly')->after('title');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete()->after('approved_by_position');
        });
    }

    public function down(): void
    {
        Schema::table('monthly_reports', function (Blueprint $table) {
            $table->dropForeign(['generated_by']);
            $table->dropColumn(['report_type', 'generated_by']);
        });
    }
};
