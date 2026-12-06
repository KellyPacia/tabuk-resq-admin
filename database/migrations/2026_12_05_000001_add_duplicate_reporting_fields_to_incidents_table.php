<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->unsignedInteger('reports_count')->default(1)->after('patients_count');
            $table->decimal('location_accuracy', 10, 2)->nullable()->after('longitude');
        });

        Schema::create('incident_reporters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('location_accuracy', 10, 2)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamps();
            $table->index(['incident_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_reporters');

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropColumn(['reports_count', 'location_accuracy']);
        });
    }
};