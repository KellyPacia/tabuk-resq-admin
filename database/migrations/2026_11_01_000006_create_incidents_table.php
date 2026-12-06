<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 20)->unique(); // e.g. RQ-2026-0001
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('caller_name')->nullable();
            $table->string('caller_phone', 20)->nullable();
            $table->string('concern')->default('Road accident');
            $table->enum('accident_type', ['motorcycle_collision', 'vehicle_collision', 'pedestrian_hit', 'hit_and_run', 'other'])->default('other');
            $table->enum('severity', ['minor', 'serious', 'life_threatening'])->nullable();
            $table->boolean('is_sos')->default(false);
            $table->enum('status', ['new', 'verified', 'dispatched', 'en_route', 'on_scene', 'transported', 'resolved', 'cancelled'])->default('new');
            $table->string('scene_location')->nullable();
            $table->foreignId('barangay_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('voice_audio_path')->nullable(); // spoken report (audio file)
            $table->text('voice_transcript')->nullable();  // speech converted to text
            $table->unsignedSmallInteger('patients_count')->nullable();
            $table->timestamp('reported_at')->useCurrent();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index('status');
            $table->index('reported_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents');
    }
};
