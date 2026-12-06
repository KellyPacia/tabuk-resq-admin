<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pcr_patient_interventions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('intervention_type_id')->constrained();
            $table->string('specify', 150)->nullable(); // used when the intervention is "Others"
            $table->unique(['pcr_patient_id', 'intervention_type_id'], 'pcr_patient_intervention_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcr_patient_interventions');
    }
};
