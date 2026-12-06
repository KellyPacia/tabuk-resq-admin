<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pcr_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', ['draft', 'submitted'])->default('draft');
            // A. Dispatch information
            $table->date('date_of_incident')->nullable();
            $table->time('time_of_call')->nullable();
            $table->string('caller_name')->nullable();
            $table->string('concern')->nullable();
            $table->string('scene_location')->nullable();
            $table->foreignId('ambulance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('responder_teams')->nullOnDelete();
            $table->time('time_en_route_scene')->nullable();
            $table->time('time_arrived_scene')->nullable();
            $table->time('time_en_route_hospital')->nullable();
            $table->time('time_arrived_hospital')->nullable();
            $table->time('time_en_route_base')->nullable();
            $table->time('time_arrived_base')->nullable();
            $table->enum('tag', ['red', 'yellow', 'green', 'black'])->nullable();
            $table->enum('emergency_type', ['trauma', 'obstetric', 'medical', 'transfer'])->nullable();
            // F. Endorsed to advance medical care / hospital care
            $table->foreignId('endorsed_hospital_id')->nullable()->constrained('facilities')->nullOnDelete();
            $table->date('endorsed_date')->nullable();
            $table->time('endorsed_time')->nullable();
            $table->string('endorsed_by')->nullable();
            $table->string('endorsed_signature_path')->nullable();
            $table->string('received_by')->nullable();
            $table->string('received_signature_path')->nullable();
            // H. Sign-off
            $table->string('prepared_by')->nullable();
            $table->string('noted_by_team_leader')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcr_reports');
    }
};
