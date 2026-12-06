<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('voice_audio_path');
        });

        // Reports filed from the mobile app record where they came from.
        Schema::table('incidents', function (Blueprint $table) {
            $table->enum('source', ['concerned_citizen', 'walk_in', 'emergency_response', 'other', 'mobile_app'])
                ->nullable()
                ->change();
        });

        Schema::table('pcr_reports', function (Blueprint $table) {
            $table->text('status_note')->nullable()->after('status');
            $table->string('vehicle', 100)->nullable()->after('scene_location');
        });

        Schema::table('pcr_patients', function (Blueprint $table) {
            $table->string('refusal_name')->nullable()->after('refused_transport');
            $table->text('refusal_reason')->nullable()->after('refusal_name');
        });

        Schema::table('pcr_vital_signs', function (Blueprint $table) {
            $table->unsignedTinyInteger('gcs')->nullable()->after('spo2');
        });
    }

    public function down(): void
    {
        Schema::table('pcr_vital_signs', function (Blueprint $table) {
            $table->dropColumn('gcs');
        });

        Schema::table('pcr_patients', function (Blueprint $table) {
            $table->dropColumn(['refusal_name', 'refusal_reason']);
        });

        Schema::table('pcr_reports', function (Blueprint $table) {
            $table->dropColumn(['status_note', 'vehicle']);
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->enum('source', ['concerned_citizen', 'walk_in', 'emergency_response', 'other'])
                ->nullable()
                ->change();
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }
};
