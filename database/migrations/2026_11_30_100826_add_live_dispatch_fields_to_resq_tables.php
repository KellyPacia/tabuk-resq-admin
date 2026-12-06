<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('last_latitude', 10, 7)->nullable()->after('duty_started_at');
            $table->decimal('last_longitude', 10, 7)->nullable()->after('last_latitude');
            $table->timestamp('last_location_at')->nullable()->after('last_longitude');
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->after('ambulance_id')
                ->constrained('facilities')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable()->after('dispatched_at');
        });

        Schema::create('incident_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();
            $table->index(['incident_id', 'changed_at']);
        });

        Schema::create('responder_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('speed', 6, 2)->nullable();
            $table->decimal('heading', 5, 2)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->index(['incident_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('responder_locations');
        Schema::dropIfExists('incident_status_histories');

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hospital_id');
            $table->dropColumn('accepted_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_latitude', 'last_longitude', 'last_location_at']);
        });
    }
};
