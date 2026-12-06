<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pcr_crew', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_report_id')->constrained()->cascadeOnDelete();
            $table->enum('crew_role', ['driver', 'spotter_logistic', 'responder']);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('signature_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcr_crew');
    }
};
