<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pcr_vital_signs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_patient_id')->constrained()->cascadeOnDelete();
            $table->time('recorded_time')->nullable();
            $table->string('bp', 15)->nullable();
            $table->unsignedSmallInteger('pulse')->nullable();
            $table->unsignedSmallInteger('respiration')->nullable();
            $table->decimal('temp', 4, 1)->nullable();
            $table->unsignedTinyInteger('spo2')->nullable();
            $table->string('o2_given', 50)->nullable();
            $table->string('medication', 150)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcr_vital_signs');
    }
};
