<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->enum('incident_category', ['road_accident', 'medical', 'other'])->default('road_accident')->after('concern');
            $table->string('cause_of_incident')->nullable()->after('incident_category'); // e.g. "Collision of 2 motorcycles"
            $table->enum('source', ['concerned_citizen', 'walk_in', 'emergency_response', 'other'])->nullable()->after('caller_phone');
            $table->foreignId('team_id')->nullable()->after('barangay_id')->constrained('responder_teams')->nullOnDelete();
            $table->foreignId('ambulance_id')->nullable()->after('team_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ambulance_id');
            $table->dropConstrainedForeignId('team_id');
            $table->dropColumn(['incident_category', 'cause_of_incident', 'source']);
        });
    }
};
