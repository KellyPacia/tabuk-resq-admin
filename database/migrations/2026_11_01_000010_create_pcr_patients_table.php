<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pcr_patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_report_id')->constrained()->cascadeOnDelete();
            // B. Patient information
            $table->string('name');
            $table->string('civil_status', 30)->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('address')->nullable();
            $table->text('religion')->nullable();            // encrypted in the model
            $table->string('condition_status', 100)->nullable(); // "Status" column on the form
            // B.1 Patient assessment (sensitive text is encrypted in the model)
            $table->text('signs_symptoms')->nullable();
            $table->text('allergies')->nullable();
            $table->text('medication')->nullable();
            $table->text('past_history')->nullable();
            $table->text('last_intake')->nullable();
            $table->text('events')->nullable();
            $table->text('remarks')->nullable();
            // G. Refusal of treatment, transport and/or evaluation
            $table->boolean('refused_evaluation')->default(false);
            $table->boolean('refused_treatment')->default(false);
            $table->boolean('refused_transport')->default(false);
            $table->string('patient_cellphone', 20)->nullable();
            $table->string('patient_signature_path')->nullable();
            $table->string('witness_name')->nullable();
            $table->string('witness_cellphone', 20)->nullable();
            $table->string('witness_signature_path')->nullable();
            $table->dateTime('refusal_datetime')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcr_patients');
    }
};
